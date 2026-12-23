<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Support;


/** Writes CBOR (RFC 8949) for test data. Byte strings are passed as {@see \AppConnect\Attestation\CborBytes}. */
final class CborWriter
{
    public static function encode(mixed $value): string
    {
        return match (true) {
            $value instanceof \AppConnect\Attestation\CborBytes => self::head(2, strlen($value->value)) . $value->value,
            is_int($value) && $value >= 0 => self::head(0, $value),
            is_int($value) => self::head(1, -1 - $value),
            is_string($value) => self::head(3, strlen($value)) . $value,
            is_bool($value) => chr($value ? 0xF5 : 0xF4),
            $value === null => chr(0xF6),
            is_array($value) && array_is_list($value) => self::head(4, count($value)) . implode('', array_map([self::class, 'encode'], $value)),
            is_array($value) => self::map($value),
            default => throw new \InvalidArgumentException('Not encodable'),
        };
    }

    /** @param array<array-key, mixed> $map */
    private static function map(array $map): string
    {
        $out = self::head(5, count($map));
        foreach ($map as $key => $item) {
            $out .= self::encode($key) . self::encode($item);
        }
        return $out;
    }

    public static function head(int $major, int $argument): string
    {
        $type = $major << 5;
        return match (true) {
            $argument < 24 => chr($type | $argument),
            $argument < 0x100 => chr($type | 24) . chr($argument),
            $argument < 0x10000 => chr($type | 25) . pack('n', $argument),
            $argument < 0x100000000 => chr($type | 26) . pack('N', $argument),
            default => chr($type | 27) . pack('J', $argument),
        };
    }
}
