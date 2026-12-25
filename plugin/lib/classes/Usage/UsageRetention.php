<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

use AppConnect\Settings\OperatorConfig;

/**
 * How many days the statistics keep, from APP_CONNECT_STATISTICS_RETENTION_DAYS
 * in the section "Stud.App". 0 switches counting off; the next cleanup then
 * deletes what was counted.
 */
final class UsageRetention
{
    public const DEFAULT_DAYS = 90;
    public const MAX_DAYS = 3650;

    /** The configured number of days, within 0 and {@see MAX_DAYS}. */
    public static function configured(): int
    {
        return self::days(\Config::get()->getValue(OperatorConfig::STATISTICS_RETENTION_DAYS));
    }

    public static function days(mixed $value): int
    {
        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value) === 1) {
            $value = (int) $value;
        }
        // A negative number is a typo, not "delete everything": it keeps the default.
        if (!is_int($value) || $value < 0) {
            return self::DEFAULT_DAYS;
        }
        return min(self::MAX_DAYS, $value);
    }

    private function __construct()
    {
    }
}
