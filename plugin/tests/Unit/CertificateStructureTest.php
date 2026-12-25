<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Attestation\AppIdentity;
use AppConnect\Attestation\AttestationFailure;
use AppConnect\Attestation\AttestationResult;
use AppConnect\Attestation\Certificate;
use AppConnect\Attestation\KeyAttestationVerifier;
use AppConnect\Attestation\RevocationList;
use AppConnect\Tests\Support\AttestationFactory;
use AppConnect\Tests\Support\DerWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Malformed certificates are refused like any other bad attestation, never with an error. */
final class CertificateStructureTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function malformedExtensions(): iterable
    {
        yield 'empty extension' => [DerWriter::sequence()];
        yield 'extension without value' => [DerWriter::sequence(DerWriter::tlv(0, false, 6, "\x2a\x03"))];
        yield 'extension with too many parts' => [DerWriter::sequence(
            DerWriter::tlv(0, false, 6, "\x2a\x03"),
            DerWriter::boolean(true),
            DerWriter::octets('a'),
            DerWriter::octets('b')
        )];
    }

    #[DataProvider('malformedExtensions')]
    public function testRefusesMalformedExtensions(string $extension): void
    {
        $this->expectException(AttestationFailure::class);
        $this->expectExceptionMessage('certificate-structure');

        Certificate::fromDer(self::certificate(DerWriter::integer(1), DerWriter::explicit(3, DerWriter::sequence($extension))));
    }

    public function testRefusesAnEmptyCertificateBody(): void
    {
        $certificate = Certificate::fromDer(self::certificate());

        $this->expectException(AttestationFailure::class);
        $this->expectExceptionMessage('certificate-structure');
        $certificate->serialHex();
    }

    public function testTheVerifierRefusesThemAsInvalid(): void
    {
        $factory = new AttestationFactory();
        $bad = self::certificate(DerWriter::integer(1), DerWriter::explicit(3, DerWriter::sequence(DerWriter::sequence())));
        $verifier = new KeyAttestationVerifier(AppIdentity::studApp(), $factory->anchors());

        foreach ([[$bad, $bad], [self::certificate(), self::certificate()]] as $chain) {
            $result = $verifier->verify($chain, 'challenge', time(), RevocationList::fromSerials([], time()));

            self::assertSame(AttestationResult::INVALID, $result->result);
        }
    }

    private static function certificate(string ...$tbsFields): string
    {
        return DerWriter::sequence(DerWriter::sequence(...$tbsFields), DerWriter::sequence(), DerWriter::tlv(0, false, 3, "\x00"));
    }
}
