<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;


use AppConnect\Attestation\AttestationFailure;
use AppConnect\Attestation\Cbor;
use AppConnect\Attestation\CborBytes;
use AppConnect\Tests\Support\CborWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CborTest extends TestCase
{
    public function testReadsTheTypesOfAnAttestation(): void
    {
        $value = Cbor::decode(CborWriter::encode([
            'fmt' => 'apple-appattest',
            'list' => [0, 23, 24, 255, 256, 65536, 4294967296, -1, -7, true, false, null],
            'bytes' => new CborBytes("\x00\xFF"),
            1 => 'one',
            -2 => 'minus two',
        ]));

        self::assertIsArray($value);
        self::assertSame('apple-appattest', $value['fmt']);
        self::assertSame([0, 23, 24, 255, 256, 65536, 4294967296, -1, -7, true, false, null], $value['list']);
        self::assertInstanceOf(CborBytes::class, $value['bytes']);
        self::assertSame("\x00\xFF", $value['bytes']->value);
        self::assertSame('one', $value[1]);
        self::assertSame('minus two', $value[-2]);
    }

    public function testDecodeAtReturnsTheOffsetAfterTheItem(): void
    {
        $bytes = "xx" . CborWriter::encode(['a' => 1]) . CborWriter::encode(['b' => 2]);

        [$first, $offset] = Cbor::decodeAt($bytes, 2);

        self::assertSame(['a' => 1], $first);
        self::assertSame(['b' => 2], Cbor::decode(substr($bytes, $offset)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function malformed(): iterable
    {
        yield 'empty' => ['', 'cbor-truncated'];
        yield 'truncated bytes' => ["\x45abc", 'cbor-truncated'];
        yield 'truncated length' => ["\x59\x01", 'cbor-truncated'];
        yield 'trailing bytes' => ["\x01\x02", 'cbor-trailing-bytes'];
        yield 'indefinite length' => ["\x5F\x41a\xFF", 'cbor-indefinite-or-reserved'];
        yield 'tag' => ["\xC1\x01", 'cbor-unsupported-type'];
        yield 'float' => ["\xF9\x3C\x00", 'cbor-unsupported-simple'];
        yield 'integer beyond 63 bits' => ["\x1B\x80\x00\x00\x00\x00\x00\x00\x00", 'cbor-integer-too-large'];
        yield 'invalid text' => ["\x62\xC3\x28", 'cbor-invalid-text'];
        yield 'array as key' => ["\xA1\x80\x01", 'cbor-unsupported-key'];
        yield 'duplicate key' => ["\xA2\x01\x01\x01\x02", 'cbor-duplicate-key'];
        yield 'deep nesting' => [str_repeat("\x81", 10) . "\x01", 'cbor-too-deep'];
        yield 'huge count' => ["\x9B\x00\x00\x00\x01\x00\x00\x00\x00", 'cbor-truncated'];
        yield 'too large' => ["\x5A\x00\x01\x00\x00" . str_repeat('a', 65536), 'cbor-too-large'];
    }

    #[DataProvider('malformed')]
    public function testRefusesMalformedInput(string $bytes, string $reason): void
    {
        $this->expectException(AttestationFailure::class);
        $this->expectExceptionMessage($reason);
        Cbor::decode($bytes);
    }
}
