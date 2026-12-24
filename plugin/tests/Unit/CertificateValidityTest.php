<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);


namespace AppConnect\Tests\Unit;

use AppConnect\Attestation\Certificate;
use PHPUnit\Framework\TestCase;

final class CertificateValidityTest extends TestCase
{
    private Certificate $certificate;
    private int $from;
    private int $to;

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['CN' => 'validity'], $key, ['digest_alg' => 'sha256']);
        self::assertNotFalse($csr);
        $x509 = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256'], 1);
        self::assertNotFalse($x509);
        self::assertTrue(openssl_x509_export($x509, $pem));
        $parsed = openssl_x509_parse($pem);
        self::assertIsArray($parsed);
        $this->from = $parsed['validFrom_time_t'];
        $this->to = $parsed['validTo_time_t'];
        $this->certificate = Certificate::fromPem($pem);
    }

    public function testACertificateIsValidFromItsStartToItsEnd(): void
    {
        self::assertTrue($this->certificate->isValidAt($this->from));
        self::assertTrue($this->certificate->isValidAt($this->to));
        self::assertFalse($this->certificate->isValidAt($this->to + 1));
    }

    public function testAServerClockSlightlyBehindStillAcceptsAFreshCertificate(): void
    {
        self::assertTrue($this->certificate->isValidAt($this->from - 1));
        self::assertTrue($this->certificate->isValidAt($this->from - Certificate::CLOCK_SKEW_SECONDS));
        self::assertFalse($this->certificate->isValidAt($this->from - Certificate::CLOCK_SKEW_SECONDS - 1));
    }
}
