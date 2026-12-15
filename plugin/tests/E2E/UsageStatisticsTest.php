<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * Admin → System → "Stud.App" → "Statistik": the app's requests are counted
 * anonymously by route and platform.
 */
final class UsageStatisticsTest extends E2ETestCase
{
    private static string $jar = '';

    private string $cookieJar = '';

    /** root signs in once: the web login is limited per person. */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$jar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        self::signInAsRoot(self::$jar);
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
    }

    public static function tearDownAfterClass(): void
    {
        @unlink(self::$jar);
    }

    protected function setUp(): void
    {
        $this->cookieJar = self::$jar;
    }

    public function testTheAppsRequestsAreCountedAnonymouslyByRouteAndPlatform(): void
    {
        $before = $this->usage();
        $tokens = self::pair(self::AUTOR);
        self::assertSame(200, self::me($tokens['access_token'])->status);
        self::assertSame(200, self::me($tokens['access_token'])->status);
        self::assertSame(401, self::me('not-a-token')->status, 'a request without the app token is not the app\'s');

        $usage = $this->usageAfter(static fn (array $usage): bool
            => self::calls($usage, 'GET', 'users/me', 200, 'ios') >= self::calls($before, 'GET', 'users/me', 200, 'ios') + 2);
        self::assertGreaterThanOrEqual(
            self::calls($before, 'GET', 'users/me', 200, 'ios') + 2,
            self::calls($usage, 'GET', 'users/me', 200, 'ios'),
            'counted under the route pattern with the platform of the device'
        );
        self::assertSame(
            self::calls($before, 'GET', 'users/me', 401, ''),
            self::calls($usage, 'GET', 'users/me', 401, ''),
            'the request without the app token is not counted'
        );
        self::assertGreaterThanOrEqual(1, self::calls($usage, 'POST', 'app-connect/token', 200, ''), 'the plugin\'s own routes count without a token');
        foreach ($usage['routes'] as $row) {
            self::assertSame(['method', 'route', 'status', 'platform', 'calls'], array_keys($row), 'no person, no device, no token');
        }

        $page = self::request('GET', self::url('plugins.php/appconnect/manage/statistics'), null, [], $this->cookieJar);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Aufrufe nach Art', $page->body);
        self::assertStringContainsString('users/me', $page->body);
        self::assertMatchesRegularExpression('/Verbunden sind zurzeit \d+ Geräte mit iOS/', $page->body);
        self::assertStringNotContainsString('Anna Autorin', $page->body, 'the statistics name no person');
        self::assertStringContainsString('Als CSV exportieren', $page->body);

        $csv = self::request('GET', self::url('plugins.php/appconnect/manage/statistics_csv?days=7'), null, [], $this->cookieJar);
        self::assertSame(200, $csv->status);
        self::assertStringStartsWith('text/csv', (string) $csv->header('Content-Type'));
        self::assertMatchesRegularExpression('/attachment;.*app-connect-statistik-\d{4}-\d\d-\d\d-bis-\d{4}-\d\d-\d\d\.csv/', (string) $csv->header('Content-Disposition'));
        self::assertStringStartsWith("\xEF\xBB\xBFTag;Methode;Route;Status;Plattform;Aufrufe", $csv->body);
        self::assertMatchesRegularExpression('~\n\d{4}-\d\d-\d\d;GET;"?/v1/users/me"?;200;iOS;\d+~', $csv->body);
        self::assertStringNotContainsString('Anna Autorin', $csv->body);
    }

    /** @return array{routes: list<array<string, mixed>>} */
    private function usage(): array
    {
        return ['routes' => self::helper('usage')['routes'] ?? []];
    }

    /**
     * The counts once $done holds; a request is counted after its response.
     *
     * @param \Closure(array<string, mixed>): bool $done
     * @return array{routes: list<array<string, mixed>>}
     */
    private function usageAfter(\Closure $done): array
    {
        for ($i = 0; $i < 20; $i++) {
            $usage = $this->usage();
            if ($done($usage)) {
                return $usage;
            }
            usleep(100000);
        }
        return $this->usage();
    }

    /** @param array{routes: list<array<string, mixed>>} $usage */
    private static function calls(array $usage, string $method, string $route, int $status, string $platform): int
    {
        $calls = 0;
        foreach ($usage['routes'] as $row) {
            if ($row['method'] === $method && str_ends_with((string) $row['route'], $route)
                && (int) $row['status'] === $status && $row['platform'] === $platform) {
                $calls += (int) $row['calls'];
            }
        }
        return $calls;
    }
}
