<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Mail;

/**
 * A device name in a mail of the institution. The app chooses the name, so
 * whoever connects a device to a foreign account could put a link into the
 * very mail that warns of it: mail programs turn addresses into links.
 */
final class DeviceName
{
    public static function forMail(string $name): string
    {
        $plain = preg_replace(['~[:/\\\\@]+~u', '~(?<=\S)\.(?=\p{L})~u'], ' ', $name);
        return trim((string) preg_replace('~\s+~u', ' ', (string) $plain));
    }

    private function __construct()
    {
    }
}
