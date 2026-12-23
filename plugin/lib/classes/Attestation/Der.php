<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/**
 * A small DER reader (X.690) for certificates and the attestation
 * extensions in them: one node is a tag with its contents; constructed
 * nodes give their children. Tags with high numbers (such as 704 and 709 in
 * Android's KeyDescription) are read in full. Lengths up to four bytes;
 * anything malformed throws {@see AttestationFailure}.
 */
final class Der
{
    public const CLASS_UNIVERSAL = 0;
    public const CLASS_CONTEXT = 2;

    public const BOOLEAN = 1;
    public const INTEGER = 2;
    public const BIT_STRING = 3;
    public const OCTET_STRING = 4;
    public const OID = 6;
    public const ENUMERATED = 10;
    public const SEQUENCE = 16;
    public const SET = 17;

    private const MAX_DEPTH = 16;

    private function __construct(
        public readonly int $class,
        public readonly bool $constructed,
        public readonly int $tag,
        /** The contents octets. */
        public readonly string $contents,
        /** The whole encoding: header and contents. */
        public readonly string $raw,
        private readonly int $depth,
    ) {
    }

    /** Reads one node that must fill $bytes completely. */
    public static function parse(string $bytes): self
    {
        [$node, $end] = self::readAt($bytes, 0, 0);
        if ($end !== strlen($bytes)) {
            throw new AttestationFailure('der-trailing-bytes');
        }
        return $node;
    }

    /** @return list<self> the children of a constructed node */
    public function children(): array
    {
        if (!$this->constructed) {
            throw new AttestationFailure('der-not-constructed');
        }
        $children = [];
        $offset = 0;
        $length = strlen($this->contents);
        while ($offset < $length) {
            [$child, $offset] = self::readAt($this->contents, $offset, $this->depth + 1);
            $children[] = $child;
        }
        return $children;
    }

    /** The one child of an explicitly tagged or wrapping node. */
    public function only(): self
    {
        $children = $this->children();
        if (count($children) !== 1) {
            throw new AttestationFailure('der-expected-one-child');
        }
        return $children[0];
    }

    public function is(int $class, int $tag): bool
    {
        return $this->class === $class && $this->tag === $tag;
    }

    public function expect(int $tag): self
    {
        if (!$this->is(self::CLASS_UNIVERSAL, $tag)) {
            throw new AttestationFailure('der-unexpected-tag');
        }
        return $this;
    }

    /** A small INTEGER or ENUMERATED as a PHP integer. */
    public function int(): int
    {
        if ($this->class !== self::CLASS_UNIVERSAL || !in_array($this->tag, [self::INTEGER, self::ENUMERATED], true)) {
            throw new AttestationFailure('der-not-integer');
        }
        $bytes = $this->contents;
        if ($bytes === '' || strlen($bytes) > 7) {
            throw new AttestationFailure('der-integer-size');
        }
        $value = ord($bytes[0]) >= 0x80 ? -1 : 0;
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $value = ($value << 8) | ord($bytes[$i]);
        }
        return $value;
    }

    /** An INTEGER of any size as lower-case hex without leading zeros ("0" for zero). */
    public function hex(): string
    {
        $this->expect(self::INTEGER);
        $hex = ltrim(bin2hex($this->contents), '0');
        return $hex === '' ? '0' : $hex;
    }

    public function bool(): bool
    {
        $this->expect(self::BOOLEAN);
        if (strlen($this->contents) !== 1) {
            throw new AttestationFailure('der-boolean-size');
        }
        return $this->contents !== "\x00";
    }

    /** An OBJECT IDENTIFIER in dotted form. */
    public function oid(): string
    {
        $this->expect(self::OID);
        $bytes = $this->contents;
        if ($bytes === '' || (ord($bytes[strlen($bytes) - 1]) & 0x80) !== 0) {
            throw new AttestationFailure('der-invalid-oid');
        }
        $parts = [];
        $value = 0;
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $byte = ord($bytes[$i]);
            if ($value > (PHP_INT_MAX >> 7)) {
                throw new AttestationFailure('der-invalid-oid');
            }
            $value = ($value << 7) | ($byte & 0x7F);
            if (($byte & 0x80) === 0) {
                $parts[] = $value;
                $value = 0;
            }
        }
        $first = min(intdiv($parts[0], 40), 2);
        array_splice($parts, 0, 1, [$first, $parts[0] - 40 * $first]);
        return implode('.', $parts);
    }

    /** @return array{0: self, 1: int} the node at $offset and the offset after it */
    private static function readAt(string $bytes, int $offset, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new AttestationFailure('der-too-deep');
        }
        $start = $offset;
        $length = strlen($bytes);
        if ($offset >= $length) {
            throw new AttestationFailure('der-truncated');
        }
        $first = ord($bytes[$offset++]);
        $class = $first >> 6;
        $constructed = ($first & 0x20) !== 0;
        $tag = $first & 0x1F;
        if ($tag === 0x1F) {
            $tag = 0;
            do {
                if ($offset >= $length || $tag > 0xFFFFFF) {
                    throw new AttestationFailure('der-invalid-tag');
                }
                $byte = ord($bytes[$offset++]);
                $tag = ($tag << 7) | ($byte & 0x7F);
            } while (($byte & 0x80) !== 0);
        }
        if ($offset >= $length) {
            throw new AttestationFailure('der-truncated');
        }
        $size = ord($bytes[$offset++]);
        if ($size === 0x80) {
            throw new AttestationFailure('der-indefinite-length');
        }
        if ($size > 0x80) {
            $count = $size & 0x7F;
            if ($count > 4 || $offset + $count > $length) {
                throw new AttestationFailure('der-invalid-length');
            }
            $size = 0;
            for ($i = 0; $i < $count; $i++) {
                $size = ($size << 8) | ord($bytes[$offset++]);
            }
        }
        if ($size > $length - $offset) {
            throw new AttestationFailure('der-truncated');
        }
        $node = new self(
            $class,
            $constructed,
            $tag,
            substr($bytes, $offset, $size),
            substr($bytes, $start, $offset - $start + $size),
            $depth
        );
        return [$node, $offset + $size];
    }
}
