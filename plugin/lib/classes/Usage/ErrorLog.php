<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

/**
 * The anonymous error log: one row per app request that likely went wrong
 * (a 5xx of the core or the plugin, or a plugin 4xx that means the app sent
 * something wrong; {@see Classification}). It keeps, without any person,
 * device or token: when it happened, the HTTP method and status, the route
 * pattern (never a concrete id), the plugin error code where there is one,
 * the device platform, the app version the request announced, the core and
 * plugin versions, a short fixed title and a random reference
 * ({@see ErrorReference}) the app can show. Every logged error carries a
 * reference, a core 5xx without its own code included, and the same
 * reference goes as a marker into the server's PHP error log
 * ({@see ErrorLog::marker()}), so the operator finds the row and the core's
 * stack trace of the same request. Correct rejections and core 4xx are not
 * logged here, only counted in {@see UsageStore}. Kept for the same number
 * of days as the statistics ({@see UsageRetention}).
 */
final class ErrorLog
{
    /**
     * Records one error. All strings are trimmed to the column width; the
     * version and reference strings keep only plain characters, so nothing a
     * request sends can carry markup or control bytes into the log.
     */
    public function record(
        int $at,
        string $method,
        string $route,
        int $status,
        string $reason,
        string $platform,
        string $appVersion,
        string $coreVersion,
        string $pluginVersion,
        string $title,
        string $reference
    ): void {
        \DBManager::get()->execute(
            'INSERT INTO `app_connect_errors`
                (`at`, `method`, `route`, `status`, `reason`, `platform`,
                 `app_version`, `core_version`, `plugin_version`, `title`, `reference`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $at,
                $method,
                $route,
                $status,
                self::tidy($reason, 64),
                $platform,
                self::version($appVersion),
                self::version($coreVersion),
                self::version($pluginVersion),
                self::tidy($title, 191),
                self::version($reference),
            ]
        );
    }

    /**
     * The most recent errors, newest first.
     *
     * @return list<array{at: int, method: string, route: string, status: int, reason: string,
     *     platform: string, app_version: string, core_version: string, plugin_version: string,
     *     title: string, reference: string}>
     */
    public function recent(int $limit): array
    {
        $limit = max(1, min(1000, $limit));
        return array_map(static fn (array $row): array => [
            'at' => (int) $row['at'],
            'method' => (string) $row['method'],
            'route' => (string) $row['route'],
            'status' => (int) $row['status'],
            'reason' => (string) $row['reason'],
            'platform' => (string) $row['platform'],
            'app_version' => (string) $row['app_version'],
            'core_version' => (string) $row['core_version'],
            'plugin_version' => (string) $row['plugin_version'],
            'title' => (string) $row['title'],
            'reference' => (string) $row['reference'],
        ], \DBManager::get()->fetchAll(
            'SELECT `at`, `method`, `route`, `status`, `reason`, `platform`,
                    `app_version`, `core_version`, `plugin_version`, `title`, `reference`
               FROM `app_connect_errors` ORDER BY `at` DESC, `id` DESC LIMIT ' . $limit
        ));
    }

    /** How many errors are stored. */
    public function count(): int
    {
        return (int) \DBManager::get()->fetchColumn('SELECT COUNT(*) FROM `app_connect_errors`');
    }

    /**
     * The one line written to the server's PHP error log for a logged error.
     * A search for the reference finds it, and the core's stack trace of the
     * same request stands next to it, so a core error without its own code is
     * still quick to track down. It holds only the reference, status, method
     * and route pattern: no person, device, token or concrete id.
     */
    public static function marker(string $reference, int $status, string $method, string $route): string
    {
        return sprintf('app-connect error [%s] %d %s %s', $reference, $status, $method, $route);
    }

    /**
     * Deletes the errors before the retention period; with 0 days everything.
     *
     * @return int deleted rows
     */
    public function purge(int $retentionDays, \DateTimeImmutable $today): int
    {
        $db = \DBManager::get();
        if ($retentionDays <= 0) {
            return (int) $db->execute('DELETE FROM `app_connect_errors`');
        }
        $firstDay = UsageStore::firstDay($retentionDays, $today);
        return (int) $db->execute(
            'DELETE FROM `app_connect_errors` WHERE `at` < ?',
            [(int) strtotime($firstDay . ' 00:00:00')]
        );
    }

    private static function tidy(string $value, int $max): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '';
        return mb_substr(trim($value), 0, $max);
    }

    /** A version or reference string: plain characters only, at most 32. */
    private static function version(string $value): string
    {
        return mb_substr((string) preg_replace('/[^A-Za-z0-9.+_\- ]/', '', $value), 0, 32);
    }
}
