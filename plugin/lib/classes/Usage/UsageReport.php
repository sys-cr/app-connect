<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

/** How the statistics page arranges the counts. */
final class UsageReport
{
    /** Periods offered in the statistics, in days. */
    public const PERIODS = [7, 30, 90, 365];

    /**
     * The periods to choose from: those within the retention, and the retention itself.
     *
     * @return list<int>
     */
    public static function periods(int $retention): array
    {
        if ($retention <= 0) {
            return [];
        }
        $periods = array_values(array_filter(self::PERIODS, static fn (int $days): bool => $days < $retention));
        $periods[] = $retention;
        return $periods;
    }

    /**
     * One row per day with the calls of each platform.
     *
     * @param list<array{day: string, platform: string, calls: int}> $rows
     * @return list<array{day: string, ios: int, android: int, other: int, total: int}>
     */
    public static function byDay(array $rows): array
    {
        $days = [];
        foreach ($rows as $row) {
            $day = $days[$row['day']] ??= ['day' => $row['day'], 'ios' => 0, 'android' => 0, 'other' => 0, 'total' => 0];
            $column = in_array($row['platform'], ['ios', 'android'], true) ? $row['platform'] : 'other';
            $day[$column] += $row['calls'];
            $day['total'] += $row['calls'];
            $days[$row['day']] = $day;
        }
        return array_values($days);
    }
    private function __construct()
    {
    }
}
