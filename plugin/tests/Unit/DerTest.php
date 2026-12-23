<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;


use AppConnect\Attestation\AttestationFailure;
use AppConnect\Attestation\Der;
use AppConnect\Tests\Support\DerWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DerTest extends TestCase
{
    public function testReadsNestedStructuresAndHighTags(): void
    {
        $node = Der::parse(DerWriter::sequence(
            DerWriter::integer(300),
            DerWriter::enumerated(2),
            DerWriter::octets(str_repeat('x', 200)),
            DerWriter::boolean(true),
            DerWriter::explicit(709, DerWriter::octets('app')),
            "\x06\x0A\x2B\x06\x01\x04\x01\xD6\x79\x02\x01\x11"
        ));

        $children = $node->expect(Der::SEQUENCE)->children();
        self::assertSame(300, $children[0]->int());
        self::assertSame(2, $children[1]->int());
        self::assertSame(200, strlen($children[2]->expect(Der::OCTET_STRING)->contents));
        self::assertTrue($children[3]->bool());
        self::assertTrue($children[4]->is(Der::CLASS_CONTEXT, 709));
        self::assertSame('app', $children[4]->only()->contents);
        self::assertSame('1.3.6.1.4.1.11129.2.1.17', $children[5]->oid());
    }

    public function testIntegersAsHexDropLeadingZeros(): void
    {
        self::assertSame('80', Der::parse("\x02\x02\x00\x80")->hex());
        self::assertSame('0', Der::parse("\x02\x01\x00")->hex());
        self::assertSame(-1, Der::parse("\x02\x01\xFF")->int());
    }

    /** @return iterable<string, array{string, string}> */
    public static function malformed(): iterable
    {
        yield 'empty' => ['', 'der-truncated'];
        yield 'truncated contents' => ["\x04\x05abc", 'der-truncated'];
        yield 'indefinite length' => ["\x30\x80\x00\x00", 'der-indefinite-length'];
        yield 'length of five bytes' => ["\x04\x85\x00\x00\x00\x00\x01a", 'der-invalid-length'];
        yield 'trailing bytes' => ["\x05\x00\x05", 'der-trailing-bytes'];
        yield 'unterminated high tag' => ["\xBF\x85", 'der-invalid-tag'];
    }

    #[DataProvider('malformed')]
    public function testRefusesMalformedInput(string $bytes, string $reason): void
    {
        $this->expectException(AttestationFailure::class);
        $this->expectExceptionMessage($reason);
        Der::parse($bytes);
    }

    public function testRefusesTooDeepNesting(): void
    {
        $value = DerWriter::octets('x');
        for ($i = 0; $i < 20; $i++) {
            $value = DerWriter::sequence($value);
        }
        $node = Der::parse($value);

        $this->expectException(AttestationFailure::class);
        $this->expectExceptionMessage('der-too-deep');
        for ($i = 0; $i < 20; $i++) {
            $node = $node->only();
        }
    }

    public function testWrongTypesAreRefused(): void
    {
        $this->expectException(AttestationFailure::class);
        Der::parse(DerWriter::octets('x'))->int();
    }
}
