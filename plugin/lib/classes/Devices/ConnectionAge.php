<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Devices;

use AppConnect\Settings\OperatorConfig;

/**
 * The longest an app connection may live, from APP_CONNECT_MAX_CONNECTION_DAYS,
 * counted from the moment the device was connected. After that its refresh
 * is refused and the app has to be connected anew. 0 means no limit.
 */
final class ConnectionAge
{
    public const MAX_DAYS = 3650;

    /** The configured number of days, within 0 and {@see MAX_DAYS}. */
    public static function configuredDays(): int
    {
        return self::days(\Config::get()->getValue(OperatorConfig::MAX_CONNECTION_DAYS));
    }

    public static function days(mixed $value): int
    {
        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value) === 1) {
            $value = (int) $value;
        }
        if (!is_int($value)) {
            return 0;
        }
        return max(0, min(self::MAX_DAYS, $value));
    }

    /** Whether a connection made at $pairedAt is past its maximum age at $now. */
    public static function isOver(int $pairedAt, int $days, int $now): bool
    {
        return $days > 0 && $now - $pairedAt >= $days * 86400;
    }

    private function __construct()
    {
    }
}
