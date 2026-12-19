<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Usage\RouteLabel;
use AppConnect\Usage\UsageReport;
use AppConnect\Usage\UsageRetention;
use AppConnect\Usage\UsageStore;
use PHPUnit\Framework\TestCase;

/** The statistics of the app's requests: what counts, under which label, for how long. */
final class UsageTest extends TestCase
{
    public function testTheLabelIsTheMatchedPatternNeverAConcretePath(): void
    {
        self::assertSame('/v1/courses/{id}/memberships', RouteLabel::of('/v1/courses/{id}/memberships'));
        self::assertSame('', RouteLabel::of(null));
        self::assertSame('', RouteLabel::of(''));
        self::assertSame('', RouteLabel::of('courses'));
        self::assertSame('', RouteLabel::of('/v1/' . str_repeat('a', 200)));
        self::assertSame('', RouteLabel::of("/v1/a\nb"));
    }

    public function testOnlyJsonApiRequestsAndTheOwnRoutesAreLookedAt(): void
    {
        self::assertTrue(RouteLabel::isJsonApi('/studip/jsonapi.php/v1/users/me'));
        self::assertFalse(RouteLabel::isJsonApi('/studip/dispatch.php/start'));
        self::assertTrue(RouteLabel::isOwnRoute('/jsonapi.php/v1/app-connect/discovery'));
        self::assertFalse(RouteLabel::isOwnRoute('/jsonapi.php/v1/users/me'));
    }

    public function testTheMethodIsOneOfAFewKnownOnes(): void
    {
        self::assertSame('GET', RouteLabel::method('get'));
        self::assertSame('DELETE', RouteLabel::method('DELETE'));
        self::assertSame('OTHER', RouteLabel::method('PROPFIND'));
        self::assertSame('OTHER', RouteLabel::method(null));
    }

    public function testTheRetentionIsBetweenZeroAndTenYears(): void
    {
        self::assertSame(90, UsageRetention::days(90));
        self::assertSame(30, UsageRetention::days(' 30 '));
        self::assertSame(0, UsageRetention::days(0));
        self::assertSame(0, UsageRetention::days(-5));
        self::assertSame(UsageRetention::MAX_DAYS, UsageRetention::days(99999));
        self::assertSame(UsageRetention::DEFAULT_DAYS, UsageRetention::days(null));
        self::assertSame(UsageRetention::DEFAULT_DAYS, UsageRetention::days('viele'));
    }

    public function testTodayCountsAsOneDayOfThePeriod(): void
    {
        $today = new \DateTimeImmutable('2026-12-14');
        self::assertSame('2026-12-14', UsageStore::firstDay(1, $today));
        self::assertSame('2026-12-08', UsageStore::firstDay(7, $today));
        self::assertSame('2026-12-14', UsageStore::firstDay(0, $today));
    }

    public function testThePeriodsStayWithinTheRetention(): void
    {
        self::assertSame([7, 30, 90], UsageReport::periods(90));
        self::assertSame([7, 14], UsageReport::periods(14));
        self::assertSame([7, 30, 90, 365, 400], UsageReport::periods(400));
        self::assertSame([], UsageReport::periods(0));
    }

    public function testTheDaysAddUpPerPlatform(): void
    {
        self::assertSame([
            ['day' => '2026-12-14', 'ios' => 3, 'android' => 2, 'other' => 1, 'total' => 6],
            ['day' => '2026-12-13', 'ios' => 0, 'android' => 4, 'other' => 0, 'total' => 4],
        ], UsageReport::byDay([
            ['day' => '2026-12-14', 'platform' => '', 'calls' => 1],
            ['day' => '2026-12-14', 'platform' => 'android', 'calls' => 2],
            ['day' => '2026-12-14', 'platform' => 'ios', 'calls' => 3],
            ['day' => '2026-12-13', 'platform' => 'android', 'calls' => 4],
        ]));
    }

    public function testThePeriodShownIsTheRequestedOneOrTheLongest(): void
    {
        self::assertSame(30, UsageReport::period(30, [7, 30, 90]));
        self::assertSame(90, UsageReport::period(31, [7, 30, 90]));
        self::assertSame(0, UsageReport::period(30, []));
    }

    public function testTheCsvHoldsTheStoredRowsWithAHeaderAndPlatformWords(): void
    {
        self::assertSame([
            ['Tag', 'Methode', 'Route', 'Status', 'Grund', 'Plattform', 'Aufrufe'],
            ['2026-12-14', 'GET', '/v1/users/{id}', 200, '', 'iOS', 3],
            ['2026-12-14', 'GET', '/v1/app-connect/user-events', 422, 'app-connect-invalid-timestamp', 'ohne Gerät', 1],
        ], UsageReport::csv(
            [
                ['day' => '2026-12-14', 'method' => 'GET', 'route' => '/v1/users/{id}', 'status' => 200, 'reason' => '', 'platform' => 'ios', 'calls' => 3],
                ['day' => '2026-12-14', 'method' => 'GET', 'route' => '/v1/app-connect/user-events', 'status' => 422, 'reason' => 'app-connect-invalid-timestamp', 'platform' => '', 'calls' => 1],
            ],
            ['Tag', 'Methode', 'Route', 'Status', 'Grund', 'Plattform', 'Aufrufe'],
            ['ios' => 'iOS', 'android' => 'Android', 'none' => 'ohne Gerät']
        ));
        self::assertSame(
            'app-connect-statistik-2026-11-16-bis-2026-12-15.csv',
            UsageReport::csvFilename('2026-11-16', '2026-12-15')
        );
    }
}
