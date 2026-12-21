<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Integration;

use AppConnect\Usage\ErrorLog;

/**
 * The anonymous error log keeps one row per logged request, newest first,
 * drops anything but plain characters from the versions and reference, and
 * keeps only its retention period.
 */
final class ErrorLogTest extends IntegrationTestCase
{
    public function testAnErrorIsStoredAndReadBackNewestFirst(): void
    {
        $log = new ErrorLog();
        $log->record(1_700_000_000, 'GET', '/v1/app-connect/user-events', 422, 'app-connect-invalid-timestamp', 'ios', '1.4.0', '6.3.1', '1.2.7', 'since must be a unix timestamp', 'a1b2c3d4e5');
        $log->record(1_700_000_050, 'GET', '/v1/users/{id}/schedule', 500, '', 'android', '', '6.3.1', '1.2.7', '', 'ffffffffff');

        $rows = $log->recent(10);
        self::assertCount(2, $rows);
        self::assertSame(1_700_000_050, $rows[0]['at'], 'newest first');
        self::assertSame(500, $rows[0]['status']);
        self::assertSame('', $rows[0]['reason']);
        self::assertSame([
            'at' => 1_700_000_000,
            'method' => 'GET',
            'route' => '/v1/app-connect/user-events',
            'status' => 422,
            'reason' => 'app-connect-invalid-timestamp',
            'platform' => 'ios',
            'app_version' => '1.4.0',
            'core_version' => '6.3.1',
            'plugin_version' => '1.2.7',
            'title' => 'since must be a unix timestamp',
            'reference' => 'a1b2c3d4e5',
        ], $rows[1]);
        self::assertSame(2, $log->count());
    }

    public function testVersionsAndReferenceKeepOnlyPlainCharacters(): void
    {
        $log = new ErrorLog();
        $log->record(1_700_000_000, 'GET', '/v1/a', 500, '', 'ios', "1.4.0<script>\t", '6.3', '1.2.7', "a\nb", 'ref');

        $row = $log->recent(1)[0];
        self::assertSame('1.4.0script', $row['app_version'], 'no markup, no control bytes');
        self::assertSame('a b', $row['title'], 'control bytes in the cause become a space');
    }

    public function testAnErrorIsFoundByItsReference(): void
    {
        $log = new ErrorLog();
        $log->record(1_700_000_000, 'GET', '/v1/a', 500, '', '', '', '', '', '', 'a1b2c3d4e5');
        $log->record(1_700_000_001, 'GET', '/v1/a', 500, '', '', '', '', '', '', 'ffffffffff');

        self::assertSame(['a1b2c3d4e5'], array_column($log->recent(10, 'A1B2C3'), 'reference'));
        self::assertSame([], $log->recent(10, 'zzz'));
        self::assertCount(2, $log->recent(10, ''));
    }

    public function testTheHourTakesOnlySoManyErrorsOfOneKind(): void
    {
        $log = new ErrorLog();
        $now = 1_700_000_000;
        for ($i = 0; $i < ErrorLog::PER_HOUR; $i++) {
            self::assertTrue($log->hasRoom(500, '', $now));
            $log->record($now, 'GET', '/v1/a', 500, '', '', '', '', '', '', 'r');
        }
        self::assertFalse($log->hasRoom(500, '', $now + 60));
        self::assertTrue($log->hasRoom(500, 'app-connect-ical-key-failed', $now + 60), 'another reason has its own room');
        self::assertTrue($log->hasRoom(500, '', $now + 3601), 'an hour later there is room again');
    }

    public function testOnlyTheRetentionPeriodIsKept(): void
    {
        $log = new ErrorLog();
        $today = new \DateTimeImmutable('2026-12-14');
        $old = (int) strtotime('2026-09-01 12:00:00');
        $recent = (int) strtotime('2026-12-14 08:00:00');
        $log->record($old, 'GET', '/v1/a', 500, '', 'ios', '', '', '', '', 'old');
        $log->record($recent, 'GET', '/v1/a', 500, '', 'ios', '', '', '', '', 'new');

        self::assertSame(1, $log->purge(90, $today));
        self::assertSame(1, $log->count());
        self::assertSame('new', $log->recent(10)[0]['reference']);
        self::assertSame(1, $log->purge(0, $today));
        self::assertSame(0, $log->count());
    }
}
