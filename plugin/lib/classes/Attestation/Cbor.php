<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * A small CBOR reader (RFC 8949) for the objects of Apple's App Attest:
 * unsigned and negative integers, byte and text strings, arrays, maps and
 * the simple values false, true and null. Lengths are definite only; tags
 * and floats are refused. Byte strings come back as {@see CborBytes}, text
 * strings as PHP strings, maps as PHP arrays.
 *
 * Input is limited to {@see self::MAX_SIZE} bytes and a nesting depth of
 * {@see self::MAX_DEPTH}; anything malformed throws {@see AttestationFailure}.
 */
final class Cbor
{
    public const MAX_SIZE = 65536;
    public const MAX_DEPTH = 8;

    private function __construct(private readonly string $bytes, private int $offset)
    {
    }

    /** Decodes one item that must fill $bytes completely. */
    public static function decode(string $bytes): mixed
    {
        [$value, $end] = self::decodeAt($bytes, 0);
        if ($end !== strlen($bytes)) {
            throw new AttestationFailure('cbor-trailing-bytes');
        }
        return $value;
    }

    /**
     * Decodes one item starting at $offset and returns it with the offset
     * right after it, for items embedded in other data.
     *
     * @return array{0: mixed, 1: int}
     */
    public static function decodeAt(string $bytes, int $offset): array
    {
        if (strlen($bytes) > self::MAX_SIZE) {
            throw new AttestationFailure('cbor-too-large');
        }
        $reader = new self($bytes, $offset);
        $value = $reader->item(0);
        return [$value, $reader->offset];
    }

    private function item(int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new AttestationFailure('cbor-too-deep');
        }
        $initial = ord($this->take(1));
        $major = $initial >> 5;
        $info = $initial & 0x1F;
        if ($major === 7) {
            return match ($info) {
                20 => false,
                21 => true,
                22 => null,
                default => throw new AttestationFailure('cbor-unsupported-simple'),
            };
        }
        $argument = $this->argument($info);
        switch ($major) {
            case 0:
                return $argument;
            case 1:
                return -1 - $argument;
            case 2:
                return new CborBytes($this->take($argument));
            case 3:
                $text = $this->take($argument);
                if (!mb_check_encoding($text, 'UTF-8')) {
                    throw new AttestationFailure('cbor-invalid-text');
                }
                return $text;
            case 4:
                $list = [];
                for ($i = 0; $i < $argument; $i++) {
                    $list[] = $this->item($depth + 1);
                }
                return $list;
            case 5:
                $map = [];
                for ($i = 0; $i < $argument; $i++) {
                    $key = $this->item($depth + 1);
                    if (!is_int($key) && !is_string($key)) {
                        throw new AttestationFailure('cbor-unsupported-key');
                    }
                    if (array_key_exists($key, $map)) {
                        throw new AttestationFailure('cbor-duplicate-key');
                    }
                    $map[$key] = $this->item($depth + 1);
                }
                return $map;
            default:
                throw new AttestationFailure('cbor-unsupported-type');
        }
    }

    /** The argument of the head: the value, a length or a count. */
    private function argument(int $info): int
    {
        if ($info < 24) {
            return $info;
        }
        $size = match ($info) {
            24 => 1,
            25 => 2,
            26 => 4,
            27 => 8,
            default => throw new AttestationFailure('cbor-indefinite-or-reserved'),
        };
        $raw = $this->take($size);
        if ($size === 8 && ord($raw[0]) >= 0x80) {
            // Beyond PHP_INT_MAX; nothing in an attestation is that large.
            throw new AttestationFailure('cbor-integer-too-large');
        }
        $value = 0;
        for ($i = 0; $i < $size; $i++) {
            $value = ($value << 8) | ord($raw[$i]);
        }
        return $value;
    }

    private function take(int $length): string
    {
        if ($length < 0 || $length > strlen($this->bytes) - $this->offset) {
            throw new AttestationFailure('cbor-truncated');
        }
        $part = substr($this->bytes, $this->offset, $length);
        $this->offset += $length;
        return $part;
    }
}
