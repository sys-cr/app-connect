<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * Checks an Android Key Attestation chain offline against Google's hardware
 * attestation roots: the chain itself, its kind, the revocation list, and in
 * the key's certificate the challenge, the security level and the app that
 * created the key (package name and signing certificate digest).
 *
 * Kinds of chain:
 * - RKP (remote key provisioning): the certificate right below the root is
 *   "Droid CA2" of Google LLC and the attestation certificate carries
 *   ProvisioningInfo. Every certificate must be valid now; they live two
 *   months at most. Below the root "Key Attestation CA1" only RKP chains are
 *   accepted; older RKP chains end at the RSA root.
 * - Factory: any other chain below Google's RSA root. Validity dates are not checked, as Google
 *   asks, so the revocation list must be current: with an outdated list the
 *   result is "outdated".
 * Anything else is invalid.
 */
final class KeyAttestationVerifier
{
    public const KEY_DESCRIPTION_OID = '1.3.6.1.4.1.11129.2.1.17';
    public const PROVISIONING_INFO_OID = '1.3.6.1.4.1.11129.2.1.30';

    public const MIN_CHAIN = 2;
    public const MAX_CHAIN = 8;

    private const TAG_ROOT_OF_TRUST = 704;
    private const TAG_APPLICATION_ID = 709;
    private const SECURITY_LEVELS = [1, 2];
    private const BOOT_STATES = [0 => 'verified', 1 => 'self-signed', 2 => 'unverified', 3 => 'failed'];

    public function __construct(private readonly AppIdentity $identity, private readonly TrustAnchors $anchors)
    {
    }

    /**
     * @param list<string> $chain DER certificates, the key's certificate first
     * @param RevocationList|null $revocations null when none was fetched yet
     * @param bool $rkpOnly refuse factory chains
     */
    public function verify(array $chain, string $challenge, int $now, ?RevocationList $revocations, bool $rkpOnly = false): AttestationResult
    {
        $kind = AttestationResult::CHAIN_NONE;
        $bootState = null;
        try {
            $certificates = $this->certificates($chain);
            $kind = $this->kind($certificates);
            if ($kind === AttestationResult::CHAIN_RKP) {
                foreach ($certificates as $certificate) {
                    if (!$certificate->isValidAt($now)) {
                        throw new AttestationFailure('chain-expired');
                    }
                }
            }
            $bootState = $this->checkKey($certificates[0], $challenge);
            // The Stud.App attests an EC key, the only kind the device's proofs and the stored key take.
            if (!$certificates[0]->hasEcKey()) {
                throw new AttestationFailure('key-not-ec');
            }
            if ($rkpOnly && $kind === AttestationResult::CHAIN_FACTORY) {
                throw new AttestationFailure('factory-chain-refused');
            }
            if ($revocations !== null) {
                foreach ($certificates as $certificate) {
                    if ($revocations->isRevoked($certificate->serialHex())) {
                        return AttestationResult::refused(AttestationResult::REVOKED, AttestationResult::FORMAT_ANDROID, $kind, 'revoked', $bootState);
                    }
                }
            }
            if ($kind === AttestationResult::CHAIN_FACTORY && ($revocations === null || !$revocations->isFresh($now))) {
                return AttestationResult::refused(AttestationResult::OUTDATED, AttestationResult::FORMAT_ANDROID, $kind, 'revocation-list-outdated', $bootState);
            }
            return AttestationResult::valid(
                AttestationResult::FORMAT_ANDROID,
                $kind,
                $certificates[0]->subjectPublicKeyInfo(),
                null,
                null,
                $bootState
            );
        } catch (AttestationFailure $failure) {
            return AttestationResult::refused(AttestationResult::INVALID, AttestationResult::FORMAT_ANDROID, $kind, $failure->getMessage(), $bootState);
        }
    }

    /**
     * Only the key's certificate may carry a KeyDescription. Every key in
     * the Keystore gets one in its certificate, also a signing key of a
     * foreign app; a certificate signed by such a key would otherwise pass
     * with a KeyDescription of the signer's choosing.
     *
     * @param list<string> $chain
     * @return non-empty-list<Certificate> each signed by the next
     */
    private function certificates(array $chain): array
    {
        if (count($chain) < self::MIN_CHAIN || count($chain) > self::MAX_CHAIN) {
            throw new AttestationFailure('chain-length');
        }
        $certificates = array_map(static fn (string $der): Certificate => Certificate::fromDer($der), array_values($chain));
        for ($i = 0, $n = count($certificates) - 1; $i < $n; $i++) {
            if ($certificates[$i + 1]->extension(self::KEY_DESCRIPTION_OID) !== null) {
                throw new AttestationFailure('key-description-above-key');
            }
            if (!$certificates[$i]->isSignedBy($certificates[$i + 1])) {
                throw new AttestationFailure('chain-signature');
            }
        }
        return $certificates;
    }

    /** @param non-empty-list<Certificate> $certificates */
    private function kind(array $certificates): string
    {
        $root = $certificates[count($certificates) - 1];
        $ca1 = $this->anchors->matches(TrustAnchors::GOOGLE_CA1, $root);
        if (!$ca1 && !$this->anchors->matches(TrustAnchors::GOOGLE_RSA, $root)) {
            throw new AttestationFailure('chain-root');
        }
        if (count($certificates) >= 3) {
            $belowRoot = $certificates[count($certificates) - 2]->subject();
            if (($belowRoot['CN'] ?? null) === 'Droid CA2' && ($belowRoot['O'] ?? null) === 'Google LLC'
                && $certificates[1]->extension(self::PROVISIONING_INFO_OID) !== null) {
                return AttestationResult::CHAIN_RKP;
            }
        }
        // Google signs remotely provisioned keys only below CA1 now; below the
        // RSA root everything else is a key installed in the factory.
        if ($ca1) {
            throw new AttestationFailure('chain-not-rkp');
        }
        return AttestationResult::CHAIN_FACTORY;
    }

    /**
     * Checks the KeyDescription of the key's certificate and returns the
     * verified boot state, which is only counted.
     */
    private function checkKey(Certificate $leaf, string $challenge): ?string
    {
        $extension = $leaf->extension(self::KEY_DESCRIPTION_OID);
        if ($extension === null) {
            throw new AttestationFailure('key-description-missing');
        }
        $fields = Der::parse($extension)->expect(Der::SEQUENCE)->children();
        if (count($fields) < 8) {
            throw new AttestationFailure('key-description-structure');
        }
        if (!in_array($fields[1]->int(), self::SECURITY_LEVELS, true)
            || !in_array($fields[3]->int(), self::SECURITY_LEVELS, true)) {
            throw new AttestationFailure('security-level');
        }
        if (!hash_equals($challenge, $fields[4]->expect(Der::OCTET_STRING)->contents)) {
            throw new AttestationFailure('challenge');
        }
        $software = self::authorizations($fields[6]);
        $hardware = self::authorizations($fields[7]);
        $applicationId = $software[self::TAG_APPLICATION_ID] ?? $hardware[self::TAG_APPLICATION_ID] ?? null;
        if ($applicationId === null) {
            throw new AttestationFailure('application-id-missing');
        }
        $this->checkApplication(Der::parse($applicationId->only()->expect(Der::OCTET_STRING)->contents));

        // Only the secure hardware vouches for the boot state.
        $rootOfTrust = $hardware[self::TAG_ROOT_OF_TRUST] ?? null;
        if ($rootOfTrust === null) {
            return null;
        }
        $trust = $rootOfTrust->only()->expect(Der::SEQUENCE)->children();
        return count($trust) >= 3 ? (self::BOOT_STATES[$trust[2]->int()] ?? null) : null;
    }

    /** @return array<int, Der> the entries of an authorization list by tag, the first one of each */
    private static function authorizations(Der $list): array
    {
        $entries = [];
        foreach ($list->expect(Der::SEQUENCE)->children() as $entry) {
            if ($entry->class === Der::CLASS_CONTEXT) {
                $entries[$entry->tag] ??= $entry;
            }
        }
        return $entries;
    }

    /** Exactly the Stud.App's package, signed with one of its certificates. */
    private function checkApplication(Der $applicationId): void
    {
        $parts = $applicationId->expect(Der::SEQUENCE)->children();
        if (count($parts) !== 2) {
            throw new AttestationFailure('application-id-structure');
        }
        $packages = $parts[0]->expect(Der::SET)->children();
        if (count($packages) !== 1) {
            throw new AttestationFailure('application-packages');
        }
        $package = $packages[0]->expect(Der::SEQUENCE)->children();
        if ($package === [] || $package[0]->expect(Der::OCTET_STRING)->contents !== $this->identity->androidPackage) {
            throw new AttestationFailure('application-package');
        }
        foreach ($parts[1]->expect(Der::SET)->children() as $digest) {
            if (in_array(bin2hex($digest->expect(Der::OCTET_STRING)->contents), $this->identity->androidSigningDigests, true)) {
                return;
            }
        }
        throw new AttestationFailure('application-signature');
    }
}
