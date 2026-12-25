<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/**
 * One X.509 certificate of an attestation chain: its fields read with
 * {@see Der}, signatures and dates checked with OpenSSL.
 */
final class Certificate
{
    /** How far the server's clock may lag behind the issuer's when a certificate starts. */
    public const CLOCK_SKEW_SECONDS = 300;

    private readonly Der $tbs;
    /** @var array<string, string> extension OID → extnValue contents */
    private array $extensions = [];

    private function __construct(public readonly string $der)
    {
        $certificate = Der::parse($der)->expect(Der::SEQUENCE)->children();
        if (count($certificate) !== 3) {
            throw new AttestationFailure('certificate-structure');
        }
        $this->tbs = $certificate[0]->expect(Der::SEQUENCE);
        foreach ($this->tbs->children() as $field) {
            if ($field->is(Der::CLASS_CONTEXT, 3)) {
                foreach ($field->only()->expect(Der::SEQUENCE)->children() as $extension) {
                    $parts = $extension->expect(Der::SEQUENCE)->children();
                    if (count($parts) < 2 || count($parts) > 3) {
                        throw new AttestationFailure('certificate-structure');
                    }
                    $oid = $parts[0]->oid();
                    $value = $parts[count($parts) - 1]->expect(Der::OCTET_STRING)->contents;
                    if (isset($this->extensions[$oid])) {
                        throw new AttestationFailure('certificate-duplicate-extension');
                    }
                    $this->extensions[$oid] = $value;
                }
            }
        }
    }

    public static function fromDer(string $der): self
    {
        return new self($der);
    }

    public static function fromPem(string $pem): self
    {
        if (preg_match('/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s', $pem, $m) !== 1) {
            throw new AttestationFailure('certificate-pem');
        }
        $der = base64_decode((string) preg_replace('/\s+/', '', $m[1]), true);
        if ($der === false) {
            throw new AttestationFailure('certificate-pem');
        }
        return new self($der);
    }

    public function pem(): string
    {
        return "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($this->der), 64, "\n") . "-----END CERTIFICATE-----\n";
    }

    /** The serial number as lower-case hex without leading zeros, as Google's revocation list keys it. */
    public function serialHex(): string
    {
        return $this->fields()[1]->hex();
    }

    /** The DER SubjectPublicKeyInfo. */
    public function subjectPublicKeyInfo(): string
    {
        return $this->fields()[6]->expect(Der::SEQUENCE)->raw;
    }

    /** The contents of the extension $oid, null when the certificate has none. */
    public function extension(string $oid): ?string
    {
        return $this->extensions[$oid] ?? null;
    }

    /** @return array<string, string> the subject's attributes by short name, e.g. CN and O */
    public function subject(): array
    {
        $parsed = $this->parsed();
        $subject = is_array($parsed['subject'] ?? null) ? $parsed['subject'] : [];
        return array_map(static fn ($value): string => is_array($value) ? implode(',', $value) : (string) $value, $subject);
    }

    /**
     * Whether the certificate is valid at the given time. A certificate that starts up to
     * CLOCK_SKEW_SECONDS after it counts as valid: Apple issues the credential certificate of
     * App Attest at the moment of the attestation, and a server clock a few seconds behind would
     * otherwise refuse the genuine app.
     */
    public function isValidAt(int $now): bool
    {
        $parsed = $this->parsed();
        return is_int($parsed['validFrom_time_t'] ?? null) && is_int($parsed['validTo_time_t'] ?? null)
            && $parsed['validFrom_time_t'] - self::CLOCK_SKEW_SECONDS <= $now && $now <= $parsed['validTo_time_t'];
    }

    public function isSignedBy(self $issuer): bool
    {
        $key = openssl_pkey_get_public($issuer->pem());
        return $key !== false && openssl_x509_verify($this->pem(), $key) === 1;
    }

    /** Whether the certificate's public key is an EC key on P-256 or P-384. */
    public function hasEcKey(): bool
    {
        $key = openssl_pkey_get_public($this->pem());
        $details = $key !== false ? openssl_pkey_get_details($key) : false;
        return is_array($details) && ($details['type'] ?? null) === OPENSSL_KEYTYPE_EC
            && in_array($details['ec']['curve_name'] ?? null, ['prime256v1', 'secp384r1'], true);
    }

    /**
     * The certificate's EC public key as an uncompressed point (0x04, X, Y),
     * as App Attest hashes it into the key id.
     */
    public function uncompressedEcPoint(): string
    {
        $key = openssl_pkey_get_public($this->pem());
        $details = $key !== false ? openssl_pkey_get_details($key) : false;
        if (!is_array($details) || !is_array($details['ec'] ?? null) || !is_string($details['ec']['x'] ?? null)
            || !is_string($details['ec']['y'] ?? null)) {
            throw new AttestationFailure('certificate-not-ec');
        }
        $size = match ($details['ec']['curve_name'] ?? null) {
            'prime256v1' => 32,
            'secp384r1' => 48,
            default => throw new AttestationFailure('certificate-unexpected-curve'),
        };
        $pad = static fn (string $coordinate): string => str_pad($coordinate, $size, "\x00", STR_PAD_LEFT);
        return "\x04" . $pad($details['ec']['x']) . $pad($details['ec']['y']);
    }

    /** @return list<Der> the fields of tbsCertificate with the optional version always in front */
    private function fields(): array
    {
        $fields = $this->tbs->children();
        if ($fields === []) {
            throw new AttestationFailure('certificate-structure');
        }
        if (!$fields[0]->is(Der::CLASS_CONTEXT, 0)) {
            array_unshift($fields, $fields[0]);
        }
        if (count($fields) < 7) {
            throw new AttestationFailure('certificate-structure');
        }
        return $fields;
    }

    /** @return array<string, mixed> */
    private function parsed(): array
    {
        $parsed = openssl_x509_parse($this->pem());
        if (!is_array($parsed)) {
            throw new AttestationFailure('certificate-unreadable');
        }
        return $parsed;
    }
}
