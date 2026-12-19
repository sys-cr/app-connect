<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Integration;

use AppConnect\Usage\UsageStore;

/**
 * The anonymous request statistics lose no count under concurrent requests
 * and keep only their period.
 */
final class UsageStoreTest extends IntegrationTestCase
{
    public function testConcurrentRequestsAreAllCounted(): void
    {
        $this->concurrently(8, static function (): ?string {
            $store = new UsageStore();
            for ($i = 0; $i < 25; $i++) {
                $store->record('2026-12-14', 'GET', '/v1/users/{id}', 200, 'ios');
            }
            return null;
        });

        self::assertSame(
            [['method' => 'GET', 'route' => '/v1/users/{id}', 'calls' => 200, 'errors' => 0]],
            (new UsageStore())->routes('2026-12-01')
        );
    }

    public function testFailuresStatusesDaysAndPlatformsAreKeptApart(): void
    {
        $store = new UsageStore();
        $store->record('2026-12-13', 'GET', '/v1/users/{id}', 200, 'ios');
        $store->record('2026-12-14', 'GET', '/v1/users/{id}', 404, 'ios');
        $store->record('2026-12-14', 'POST', '', 401, '');
        $store->record('2026-12-14', 'GET', '/v1/users/{id}', 200, 'android');

        self::assertSame([
            ['method' => 'GET', 'route' => '/v1/users/{id}', 'calls' => 3, 'errors' => 1],
            ['method' => 'POST', 'route' => '', 'calls' => 1, 'errors' => 1],
        ], $store->routes('2026-12-01'));
        self::assertSame([['status' => 200, 'calls' => 2], ['status' => 401, 'calls' => 1], ['status' => 404, 'calls' => 1]], $store->statuses('2026-12-01'));
        self::assertSame([
            ['day' => '2026-12-14', 'platform' => '', 'calls' => 1],
            ['day' => '2026-12-14', 'platform' => 'android', 'calls' => 1],
            ['day' => '2026-12-14', 'platform' => 'ios', 'calls' => 1],
            ['day' => '2026-12-13', 'platform' => 'ios', 'calls' => 1],
        ], $store->days('2026-12-01'));
    }

    public function testTheExportGetsEveryRowOfThePeriodInOrder(): void
    {
        $store = new UsageStore();
        $store->record('2026-12-14', 'GET', '/v1/b', 200, 'ios');
        $store->record('2026-12-13', 'GET', '/v1/a', 200, '');
        $store->record('2026-12-14', 'GET', '/v1/a', 422, 'android', 'app-connect-invalid-timestamp');
        $store->record('2026-12-14', 'GET', '/v1/a', 422, 'android', 'app-connect-invalid-timestamp');
        $store->record('2026-11-01', 'GET', '/v1/a', 200, 'ios');

        self::assertSame([
            ['day' => '2026-12-13', 'method' => 'GET', 'route' => '/v1/a', 'status' => 200, 'reason' => '', 'platform' => '', 'calls' => 1],
            ['day' => '2026-12-14', 'method' => 'GET', 'route' => '/v1/a', 'status' => 422, 'reason' => 'app-connect-invalid-timestamp', 'platform' => 'android', 'calls' => 2],
            ['day' => '2026-12-14', 'method' => 'GET', 'route' => '/v1/b', 'status' => 200, 'reason' => '', 'platform' => 'ios', 'calls' => 1],
        ], $store->rows('2026-12-01'));
    }

    public function testTheBreakdownKeepsTheReasonAndGroupsByIt(): void
    {
        $store = new UsageStore();
        $store->record('2026-12-14', 'GET', '/v1/app-connect/user-events', 403, 'ios', 'app-connect-feature-off');
        $store->record('2026-12-14', 'GET', '/v1/app-connect/user-events', 403, 'android', 'app-connect-feature-off');
        $store->record('2026-12-14', 'GET', '/v1/app-connect/user-events', 422, 'ios', 'app-connect-invalid-timestamp');
        $store->record('2026-12-14', 'GET', '/v1/users/{id}/schedule', 500, 'ios');

        self::assertSame([
            ['method' => 'GET', 'route' => '/v1/app-connect/user-events', 'status' => 403, 'reason' => 'app-connect-feature-off', 'calls' => 2],
            ['method' => 'GET', 'route' => '/v1/app-connect/user-events', 'status' => 422, 'reason' => 'app-connect-invalid-timestamp', 'calls' => 1],
            ['method' => 'GET', 'route' => '/v1/users/{id}/schedule', 'status' => 500, 'reason' => '', 'calls' => 1],
        ], $store->breakdown('2026-12-01'));
    }

    public function testSameRouteAndStatusAreKeptApartByReason(): void
    {
        $store = new UsageStore();
        $store->record('2026-12-14', 'GET', '/v1/app-connect/user-events', 403, 'ios', 'app-connect-feature-off');
        $store->record('2026-12-14', 'GET', '/v1/app-connect/user-events', 403, 'ios', 'app-connect-sign-in-required');

        self::assertSame(
            [['status' => 403, 'calls' => 2]],
            $store->statuses('2026-12-01'),
            'the status total still sums both reasons'
        );
        self::assertCount(2, $store->breakdown('2026-12-01'), 'but the breakdown keeps the two reasons apart');
    }

    public function testOnlyThePeriodIsKept(): void
    {
        $store = new UsageStore();
        $store->record('2026-09-01', 'GET', '/v1/a', 200, 'android');
        $store->record('2026-12-14', 'GET', '/v1/a', 200, 'android');

        self::assertSame(1, $store->purge(90, new \DateTimeImmutable('2026-12-14')));
        self::assertSame(1, $store->routes('2000-01-01')[0]['calls']);
        self::assertSame(1, $store->purge(0, new \DateTimeImmutable('2026-12-14')));
        self::assertSame([], $store->routes('2000-01-01'));
    }

    public function testConnectedDevicesAreCountedPerPlatformOnly(): void
    {
        $this->device('user1', 'ios', null);
        $this->device('user2', 'ios', null);
        $this->device('user2', 'android', null);
        $this->device('user3', 'android', 5);

        self::assertSame(['ios' => 2, 'android' => 1], (new UsageStore())->connectedDevices());
    }

    public function testNewlyPairedDevicesAreCountedPerPlatformInThePeriod(): void
    {
        $from = '2026-12-10';
        $inPeriod = (int) strtotime($from . ' 12:00:00');
        $before = (int) strtotime('2026-12-09 12:00:00');
        $this->device('user1', 'ios', null, $inPeriod);
        $this->device('user2', 'android', null, $inPeriod);
        // Revoked later still counts: it was a connection made in the period.
        $this->device('user3', 'ios', 999, $inPeriod);
        // Paired before the period: not counted.
        $this->device('user4', 'ios', null, $before);

        self::assertSame(['ios' => 2, 'android' => 1], (new UsageStore())->newlyPairedDevices($from));
    }

    private function device(string $userId, string $platform, ?int $revokedAt, int $pairedAt = 1): void
    {
        \DBManager::get()->execute(
            'INSERT INTO `app_connect_devices` (`device_id`, `user_id`, `name`, `platform`, `paired_via`,
                `access_token_id`, `bound_at`, `paired_at`, `revoked_at`, `mkdate`, `chdate`)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, 1, 1)',
            [bin2hex(random_bytes(18)), $userId, 'Phone', $platform, 'pairing', bin2hex(random_bytes(8)), $pairedAt, $revokedAt]
        );
    }
}
