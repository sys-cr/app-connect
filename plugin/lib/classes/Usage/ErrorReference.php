<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

/**
 * A short random reference for a logged error. The plugin puts the same
 * reference in the error's `id` where it answers the error itself
 * ({@see \AppConnect\Routes\JsonErrors}), in the error-log row
 * ({@see ErrorLog}) and, as a marker, in the server's PHP error log
 * ({@see ErrorLog::marker()}). So the operator finds one problem across all
 * three. Ten hex characters, drawn at random; it carries no person, device,
 * token or request data.
 */
final class ErrorReference
{
    public static function generate(): string
    {
        return bin2hex(random_bytes(5));
    }

    private function __construct()
    {
    }
}
