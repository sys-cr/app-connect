<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

/**
 * The counted requests of the app, anonymous: `app_connect_usage` holds per
 * day the method, route pattern, status and platform with the number of
 * calls. No person, no device, no token: the platform comes from the device
 * the token is bound to and is all that is kept of it. One statement adds
 * one, so concurrent requests do not overwrite each other.
 *
 * App attestations are counted in the same table under the method CHECK
 * ({@see AttestationCount}); the views of the requests leave them out, and
 * {@see self::attestations()} shows them.
 */
final class UsageStore
{
    /**
     * Counts one request; $platform is "ios", "android" or "" without a
     * device, $reason the plugin error code of the answer or "" when there
     * is none (every call below 400, and every core route).
     */
    public function record(string $day, string $method, string $route, int $status, string $platform, string $reason = ''): void
    {
        \DBManager::get()->execute(
            'INSERT INTO `app_connect_usage` (`day`, `method`, `route`, `status`, `reason`, `platform`, `calls`)
             VALUES (?, ?, ?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE `calls` = `calls` + 1',
            [$day, $method, $route, $status, $reason, $platform]
        );
    }

    /**
     * Deletes the days before the retention period; with 0 days everything.
     *
     * @return int deleted rows
     */
    public function purge(int $retentionDays, \DateTimeImmutable $today): int
    {
        $db = \DBManager::get();
        if ($retentionDays <= 0) {
            return (int) $db->execute('DELETE FROM `app_connect_usage`');
        }
        return (int) $db->execute(
            'DELETE FROM `app_connect_usage` WHERE `day` < ?',
            [self::firstDay($retentionDays, $today)]
        );
    }

    /**
     * Calls and failed calls per method and route since $from (Y-m-d).
     *
     * @return list<array{method: string, route: string, calls: int, errors: int}>
     */
    public function routes(string $from): array
    {
        return array_map(static fn (array $row): array => [
            'method' => (string) $row['method'],
            'route' => (string) $row['route'],
            'calls' => (int) $row['calls'],
            'errors' => (int) $row['errors'],
        ], \DBManager::get()->fetchAll(
            'SELECT `method`, `route`, SUM(`calls`) AS `calls`,
                    SUM(CASE WHEN `status` >= 400 THEN `calls` ELSE 0 END) AS `errors`
               FROM `app_connect_usage` WHERE `day` >= ? AND `method` <> ?
              GROUP BY `method`, `route` ORDER BY `calls` DESC, `route`, `method`',
            [$from, AttestationCount::METHOD]
        ));
    }

    /**
     * Calls per method, route, status and reason since $from (Y-m-d), most
     * calls first. This is the breakdown that tells a correct rejection from
     * a real problem: the reason is the plugin error code of the answer, or
     * "" for a call below 400 and for every core route.
     *
     * @return list<array{method: string, route: string, status: int, reason: string, calls: int}>
     */
    public function breakdown(string $from): array
    {
        return array_map(static fn (array $row): array => [
            'method' => (string) $row['method'],
            'route' => (string) $row['route'],
            'status' => (int) $row['status'],
            'reason' => (string) $row['reason'],
            'calls' => (int) $row['calls'],
        ], \DBManager::get()->fetchAll(
            'SELECT `method`, `route`, `status`, `reason`, SUM(`calls`) AS `calls`
               FROM `app_connect_usage` WHERE `day` >= ? AND `method` <> ?
              GROUP BY `method`, `route`, `status`, `reason`
              ORDER BY `calls` DESC, `route`, `method`, `status`',
            [$from, AttestationCount::METHOD]
        ));
    }

    /**
     * Every stored row since $from (Y-m-d), as kept: day, method, route,
     * status, reason, platform and the number of calls. For the CSV export.
     *
     * @return list<array{day: string, method: string, route: string, status: int, reason: string, platform: string, calls: int}>
     */
    public function rows(string $from): array
    {
        return array_map(static fn (array $row): array => [
            'day' => (string) $row['day'],
            'method' => (string) $row['method'],
            'route' => (string) $row['route'],
            'status' => (int) $row['status'],
            'reason' => (string) $row['reason'],
            'platform' => (string) $row['platform'],
            'calls' => (int) $row['calls'],
        ], \DBManager::get()->fetchAll(
            'SELECT `day`, `method`, `route`, `status`, `reason`, `platform`, `calls` FROM `app_connect_usage`
              WHERE `day` >= ? ORDER BY `day`, `method`, `route`, `status`, `reason`, `platform`',
            [$from]
        ));
    }

    /**
     * Calls per status since $from.
     *
     * @return list<array{status: int, calls: int}>
     */
    public function statuses(string $from): array
    {
        return array_map(static fn (array $row): array => [
            'status' => (int) $row['status'],
            'calls' => (int) $row['calls'],
        ], \DBManager::get()->fetchAll(
            'SELECT `status`, SUM(`calls`) AS `calls` FROM `app_connect_usage` WHERE `day` >= ? AND `method` <> ?
              GROUP BY `status` ORDER BY `status`',
            [$from, AttestationCount::METHOD]
        ));
    }

    /**
     * Calls per day and platform since $from; platform "" for calls without a device.
     *
     * @return list<array{day: string, platform: string, calls: int}>
     */
    public function days(string $from): array
    {
        return array_map(static fn (array $row): array => [
            'day' => (string) $row['day'],
            'platform' => (string) $row['platform'],
            'calls' => (int) $row['calls'],
        ], \DBManager::get()->fetchAll(
            'SELECT `day`, `platform`, SUM(`calls`) AS `calls` FROM `app_connect_usage` WHERE `day` >= ? AND `method` <> ?
              GROUP BY `day`, `platform` ORDER BY `day` DESC, `platform`',
            [$from, AttestationCount::METHOD]
        ));
    }

    /**
     * Attestation checks since $from (Y-m-d) per check point, result, kind of
     * chain and platform; Android's boot states with the point "boot".
     *
     * @return list<array{point: string, result: string, chain: string, platform: string, calls: int}>
     */
    public function attestations(string $from): array
    {
        $rows = [];
        foreach (\DBManager::get()->fetchAll(
            "SELECT `route`, `platform`, SUM(`calls`) AS `calls` FROM `app_connect_usage`
              WHERE `day` >= ? AND `method` = ?
              GROUP BY `route`, `platform` ORDER BY `route`, `platform`",
            [$from, AttestationCount::METHOD]
        ) as $row) {
            $parts = explode('/', substr((string) $row['route'], strlen(AttestationCount::PREFIX)));
            $rows[] = [
                'point' => $parts[0],
                'result' => $parts[1] ?? '',
                'chain' => $parts[2] ?? '',
                'platform' => (string) $row['platform'],
                'calls' => (int) $row['calls'],
            ];
        }
        return $rows;
    }

    /**
     * The devices connected right now, per platform. A count from the device
     * table, without names or people.
     *
     * @return array{ios: int, android: int}
     */
    public function connectedDevices(): array
    {
        $counts = ['ios' => 0, 'android' => 0];
        foreach (\DBManager::get()->fetchAll(
            'SELECT `platform`, COUNT(*) AS `devices` FROM `app_connect_devices`
              WHERE `revoked_at` IS NULL GROUP BY `platform`'
        ) as $row) {
            if (array_key_exists((string) $row['platform'], $counts)) {
                $counts[(string) $row['platform']] = (int) $row['devices'];
            }
        }
        return $counts;
    }

    /**
     * Devices newly paired since $from (Y-m-d), per platform. Counts the
     * device rows whose pairing falls in the window, revoked ones included,
     * so it reflects how many connections were made in the period, not how
     * many of them still exist. No person, no device id.
     *
     * @return array{ios: int, android: int}
     */
    public function newlyPairedDevices(string $from): array
    {
        $counts = ['ios' => 0, 'android' => 0];
        $since = (int) strtotime($from . ' 00:00:00');
        foreach (\DBManager::get()->fetchAll(
            'SELECT `platform`, COUNT(*) AS `devices` FROM `app_connect_devices`
              WHERE `paired_at` >= ? GROUP BY `platform`',
            [$since]
        ) as $row) {
            if (array_key_exists((string) $row['platform'], $counts)) {
                $counts[(string) $row['platform']] = (int) $row['devices'];
            }
        }
        return $counts;
    }

    /** The first day kept: today counts as one of the $days. */
    public static function firstDay(int $days, \DateTimeImmutable $today): string
    {
        return $today->modify('-' . max(0, $days - 1) . ' days')->format('Y-m-d');
    }
}
