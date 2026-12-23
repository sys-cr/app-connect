<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/**
 * The root certificates the plugin trusts for attestations, shipped in
 * lib/resources/attestation/. A chain is anchored when its last certificate
 * carries the public key of one of them: Google issued its older RSA root
 * several times with the same key, so the key counts, not the certificate.
 */
final class TrustAnchors
{
    public const APPLE = 'apple-app-attestation-root-ca.pem';
    public const GOOGLE_RSA = 'google-hardware-attestation-root.pem';
    public const GOOGLE_CA1 = 'google-key-attestation-ca1.pem';

    /** @var array<string, Certificate> */
    private array $loaded = [];

    public function __construct(private readonly string $directory = __DIR__ . '/../../resources/attestation')
    {
    }

    public function certificate(string $name): Certificate
    {
        if (!isset($this->loaded[$name])) {
            $file = $this->directory . '/' . $name;
            $pem = is_file($file) ? file_get_contents($file) : false;
            if (!is_string($pem)) {
                throw new \RuntimeException('Missing trust anchor ' . $name);
            }
            $this->loaded[$name] = Certificate::fromPem($pem);
        }
        return $this->loaded[$name];
    }

    /** Whether $certificate carries the public key of the anchor $name. */
    public function matches(string $name, Certificate $certificate): bool
    {
        return hash_equals($this->certificate($name)->subjectPublicKeyInfo(), $certificate->subjectPublicKeyInfo());
    }
}
