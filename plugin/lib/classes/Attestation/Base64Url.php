<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/** Base64url without padding (RFC 4648 § 5), as the attestation fields carry binary values. */
final class Base64Url
{
    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** Null for anything that is not base64url; padding is tolerated. */
    public static function decode(mixed $text): ?string
    {
        if (!is_string($text) || preg_match('/^[A-Za-z0-9_-]*={0,2}$/', $text) !== 1) {
            return null;
        }
        $bytes = base64_decode(strtr(rtrim($text, '='), '-_', '+/'), true);
        return is_string($bytes) ? $bytes : null;
    }

    private function __construct()
    {
    }
}
