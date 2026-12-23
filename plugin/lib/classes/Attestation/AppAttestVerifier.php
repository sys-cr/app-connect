<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * Checks Apple App Attest objects as Apple's "Validating apps that connect
 * to your server" describes, offline against Apple's App Attest root:
 * attestations once per key, assertions for every later signature.
 *
 * The caller passes the client data hash, i.e. SHA-256 of what the app
 * signed, so Apple's sample object (whose hash is the raw challenge) can be
 * checked unchanged.
 */
final class AppAttestVerifier
{
    public const NONCE_OID = '1.2.840.113635.100.8.2';
    public const AAGUID_PRODUCTION = "appattest\x00\x00\x00\x00\x00\x00\x00";

    /** Distribution through TestFlight (2) and the App Store (4). */
    public const ALLOWED_CATEGORIES = [2, 4];

    /** Category keys in the authenticator data's extensions, as attestations and assertions name them. */
    private const CATEGORY_KEYS = ['apple_validation_category_01', 'validationCategory'];
    private const VERSION_KEYS = ['apple_bundle_version_01', 'bundleVersion'];

    /**
     * @param list<int>|null $allowedCategories null skips the category check (only for Apple's sample object)
     */
    public function __construct(
        private readonly AppIdentity $identity,
        private readonly TrustAnchors $anchors,
        private readonly ?array $allowedCategories = self::ALLOWED_CATEGORIES,
    ) {
    }

    /**
     * Checks an attestation object for the key $keyId (base64, as the app
     * got it from generateKey) and returns the key to bind; any failure is
     * an invalid result with its reason.
     */
    public function attest(string $attestationObject, string $keyId, string $clientDataHash, int $now): AttestationResult
    {
        try {
            return $this->attestOrFail($attestationObject, $keyId, $clientDataHash, $now);
        } catch (AttestationFailure $failure) {
            return AttestationResult::refused(
                AttestationResult::INVALID,
                AttestationResult::FORMAT_APPLE,
                AttestationResult::CHAIN_APPLE,
                $failure->getMessage()
            );
        }
    }

    /**
     * Checks an assertion over $clientDataHash with the bound key and
     * returns the new counter, which the caller stores.
     *
     * @throws AttestationFailure
     */
    public function assert(string $assertion, string $clientDataHash, string $publicKey, int $storedCounter): int
    {
        $object = Cbor::decode($assertion);
        if (!is_array($object) || !($object['signature'] ?? null) instanceof CborBytes
            || !($object['authenticatorData'] ?? null) instanceof CborBytes) {
            throw new AttestationFailure('assertion-structure');
        }
        $authData = $object['authenticatorData']->value;
        if (strlen($authData) < 37) {
            throw new AttestationFailure('assertion-auth-data');
        }
        $nonce = hash('sha256', $authData . $clientDataHash, true);
        $key = openssl_pkey_get_public(self::pem($publicKey));
        if ($key === false || openssl_verify($nonce, $object['signature']->value, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new AttestationFailure('assertion-signature');
        }
        if (!hash_equals($this->identity->iosRpIdHash(), substr($authData, 0, 32))) {
            throw new AttestationFailure('assertion-rp-id');
        }
        $counter = self::counter($authData);
        if ($counter <= $storedCounter) {
            throw new AttestationFailure('assertion-counter');
        }
        if (strlen($authData) > 37) {
            $this->checkCategory(self::extensions($authData, 37));
        }
        return $counter;
    }

    private function attestOrFail(string $attestationObject, string $keyId, string $clientDataHash, int $now): AttestationResult
    {
        $object = Cbor::decode($attestationObject);
        if (!is_array($object) || ($object['fmt'] ?? null) !== AttestationResult::FORMAT_APPLE
            || !is_array($object['attStmt'] ?? null) || !($object['authData'] ?? null) instanceof CborBytes) {
            throw new AttestationFailure('attestation-structure');
        }
        $x5c = $object['attStmt']['x5c'] ?? null;
        if (!is_array($x5c) || count($x5c) !== 2 || !$x5c[0] instanceof CborBytes || !$x5c[1] instanceof CborBytes) {
            throw new AttestationFailure('attestation-x5c');
        }
        $credential = Certificate::fromDer($x5c[0]->value);
        $intermediate = Certificate::fromDer($x5c[1]->value);
        $root = $this->anchors->certificate(TrustAnchors::APPLE);
        if (!$credential->isSignedBy($intermediate) || !$intermediate->isSignedBy($root)) {
            throw new AttestationFailure('attestation-chain');
        }
        if (!$credential->isValidAt($now) || !$intermediate->isValidAt($now)) {
            throw new AttestationFailure('attestation-expired');
        }

        $authData = $object['authData']->value;
        $nonce = hash('sha256', $authData . $clientDataHash, true);
        $extension = $credential->extension(self::NONCE_OID);
        $certified = $extension !== null ? Der::parse($extension)->expect(Der::SEQUENCE)->only() : null;
        if ($certified === null || !$certified->is(Der::CLASS_CONTEXT, 1)
            || !hash_equals($nonce, $certified->only()->expect(Der::OCTET_STRING)->contents)) {
            throw new AttestationFailure('attestation-nonce');
        }

        $rawKeyId = base64_decode($keyId, true);
        $point = $credential->uncompressedEcPoint();
        if ($rawKeyId === false || strlen($rawKeyId) !== 32 || !hash_equals(hash('sha256', $point, true), $rawKeyId)) {
            throw new AttestationFailure('attestation-key-id');
        }

        if (strlen($authData) < 55) {
            throw new AttestationFailure('attestation-auth-data');
        }
        if (!hash_equals($this->identity->iosRpIdHash(), substr($authData, 0, 32))) {
            throw new AttestationFailure('attestation-rp-id');
        }
        if (self::counter($authData) !== 0) {
            throw new AttestationFailure('attestation-counter');
        }
        if (substr($authData, 37, 16) !== self::AAGUID_PRODUCTION) {
            throw new AttestationFailure('attestation-environment');
        }
        $idLength = unpack('n', substr($authData, 53, 2))[1];
        if (substr($authData, 55, $idLength) !== $rawKeyId) {
            throw new AttestationFailure('attestation-credential-id');
        }
        // The COSE key follows; Apple's sample object carries extensions
        // after it without setting the "extension data" flag, so whatever
        // bytes remain are read as extensions.
        [, $offset] = Cbor::decodeAt($authData, 55 + $idLength);
        $this->checkCategory($offset < strlen($authData) ? self::extensions($authData, $offset) : []);

        return AttestationResult::valid(
            AttestationResult::FORMAT_APPLE,
            AttestationResult::CHAIN_APPLE,
            $credential->subjectPublicKeyInfo(),
            $keyId,
            0
        );
    }

    /**
     * Refuses a distribution category other than TestFlight and the App
     * Store. Without the extension (older iOS versions) there is nothing to
     * refuse. The category comes as four bytes little-endian or as a number.
     *
     * @param array<array-key, mixed> $extensions
     */
    private function checkCategory(array $extensions): void
    {
        if ($this->allowedCategories === null) {
            return;
        }
        foreach (self::CATEGORY_KEYS as $key) {
            if (!array_key_exists($key, $extensions)) {
                continue;
            }
            $value = $extensions[$key];
            $category = match (true) {
                is_int($value) => $value,
                $value instanceof CborBytes && strlen($value->value) === 4 => unpack('V', $value->value)[1],
                default => -1,
            };
            if (!in_array($category, $this->allowedCategories, true)) {
                throw new AttestationFailure('category-' . $category);
            }
        }
    }

    /** @return array<array-key, mixed> */
    private static function extensions(string $authData, int $offset): array
    {
        $extensions = Cbor::decode(substr($authData, $offset));
        if (!is_array($extensions)) {
            throw new AttestationFailure('extensions-structure');
        }
        foreach (self::VERSION_KEYS as $key) {
            if (array_key_exists($key, $extensions) && !is_string($extensions[$key])) {
                throw new AttestationFailure('extensions-version');
            }
        }
        return $extensions;
    }

    private static function counter(string $authData): int
    {
        return unpack('N', substr($authData, 33, 4))[1];
    }

    private static function pem(string $publicKey): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($publicKey), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }
}
