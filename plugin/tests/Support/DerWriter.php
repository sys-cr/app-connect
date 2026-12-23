<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Support;


/** Writes DER (X.690) for test data: just enough for KeyDescription and certificate extensions. */
final class DerWriter
{
    public static function tlv(int $class, bool $constructed, int $tag, string $contents): string
    {
        $first = ($class << 6) | ($constructed ? 0x20 : 0);
        if ($tag < 31) {
            $head = chr($first | $tag);
        } else {
            $bytes = chr($tag & 0x7F);
            for ($rest = $tag >> 7; $rest > 0; $rest >>= 7) {
                $bytes = chr(0x80 | ($rest & 0x7F)) . $bytes;
            }
            $head = chr($first | 0x1F) . $bytes;
        }
        $length = strlen($contents);
        if ($length < 0x80) {
            return $head . chr($length) . $contents;
        }
        $size = ltrim(pack('N', $length), "\x00");
        return $head . chr(0x80 | strlen($size)) . $size . $contents;
    }

    public static function sequence(string ...$items): string
    {
        return self::tlv(0, true, 16, implode('', $items));
    }

    public static function set(string ...$items): string
    {
        return self::tlv(0, true, 17, implode('', $items));
    }

    public static function integer(int $value): string
    {
        $bytes = ltrim(pack('J', $value), "\x00");
        if ($bytes === '' || (ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return self::tlv(0, false, 2, $bytes);
    }

    public static function enumerated(int $value): string
    {
        return self::tlv(0, false, 10, substr(self::integer($value), 2));
    }

    public static function octets(string $value): string
    {
        return self::tlv(0, false, 4, $value);
    }

    public static function boolean(bool $value): string
    {
        return self::tlv(0, false, 1, $value ? "\xFF" : "\x00");
    }

    /** An explicit context tag around $inner. */
    public static function explicit(int $tag, string $inner): string
    {
        return self::tlv(2, true, $tag, $inner);
    }
}
