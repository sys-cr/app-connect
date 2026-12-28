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

    /** A count with the thousands separator of the interface language. */
    public static function number(int $value): string
    {
        $english = str_starts_with((string) ($_SESSION['_language'] ?? ''), 'en');
        return number_format($value, 0, '.', $english ? ',' : '.');
    }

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
     * The period shown: the requested one if offered, else the longest.
     *
     * @param list<int> $periods
     */
    public static function period(int $requested, array $periods): int
    {
        return in_array($requested, $periods, true) ? $requested : (end($periods) ?: 0);
    }

    /**
     * The rows of the CSV export, header first. The platform is written as
     * a word; an empty route (no route matched) and an empty reason stay
     * empty.
     *
     * @param list<array{day: string, method: string, route: string, status: int, reason: string, platform: string, calls: int}> $rows
     * @param list<string> $header seven column names
     * @param array{ios: string, android: string, none: string} $platforms
     * @return list<list<string|int>>
     */
    public static function csv(array $rows, array $header, array $platforms): array
    {
        $csv = [$header];
        foreach ($rows as $row) {
            $csv[] = [
                $row['day'],
                $row['method'],
                $row['route'],
                $row['status'],
                $row['reason'],
                $platforms[$row['platform']] ?? $platforms['none'],
                $row['calls'],
            ];
        }
        return $csv;
    }

    /** The file name of the export for the period from $from to $to (Y-m-d). */
    public static function csvFilename(string $from, string $to): string
    {
        return sprintf('app-connect-statistik-%s-bis-%s.csv', $from, $to);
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
