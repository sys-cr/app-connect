<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

/**
 * Carries the reason of the error the plugin returned from the route handler,
 * where it is known, to {@see \AppConnect\Account\AppRequestGate} after the
 * response, where the request is counted and, if it is a problem, written to
 * the error log. The plugin's error helper ({@see \AppConnect\Routes\JsonErrors})
 * notes it. Statics live for one request only, so nothing leaks between
 * requests; a later note of the same request replaces the earlier one.
 */
final class ErrorContext
{
    private static ?int $status = null;
    private static string $code = '';
    private static string $title = '';
    private static string $reference = '';

    public static function note(int $status, string $code, string $title, string $reference = ''): void
    {
        self::$status = $status;
        self::$code = $code;
        self::$title = $title;
        self::$reference = $reference;
    }

    public static function code(): string
    {
        return self::$code;
    }

    public static function title(): string
    {
        return self::$title;
    }

    public static function reference(): string
    {
        return self::$reference;
    }

    /** Forgets the noted error; for tests that run several in one process. */
    public static function reset(): void
    {
        self::$status = null;
        self::$code = '';
        self::$title = '';
        self::$reference = '';
    }

    private function __construct()
    {
    }
}
