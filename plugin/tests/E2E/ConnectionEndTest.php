<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * What else ends an app connection: a new password, a used-up refresh
 * token that comes back, and the operator's maximum age.
 */
final class ConnectionEndTest extends E2ETestCase
{
    private const PERSON = 'e2e_secure';

    protected function tearDown(): void
    {
        self::helper('config', 'APP_CONNECT_MAX_CONNECTION_DAYS', '0');
        self::helper('set-password', self::PERSON, 'testing');
        self::helper('end-devices', self::PERSON);
    }

    public function testANewPasswordEndsEveryConnection(): void
    {
        $first = self::pair(self::PERSON);
        $second = self::pair(self::PERSON);

        self::helper('set-password', self::PERSON, 'Neu-' . bin2hex(random_bytes(6)));

        foreach ([$first, $second] as $tokens) {
            self::assertRefreshRefused(self::refresh($tokens['refresh_token']));
            self::assertNotNull(self::device(self::PERSON, $tokens['device_id'])['revoked_at']);
            self::assertSame(401, self::me($tokens['access_token'])->status);
        }
    }

    public function testAUsedUpRefreshTokenRepeatedAtOnceCountsAsARetry(): void
    {
        $tokens = self::pair(self::PERSON);
        $next = self::refresh($tokens['refresh_token'])->json();

        self::assertRefreshRefused(self::refresh($tokens['refresh_token']));

        self::assertNull(self::device(self::PERSON, $tokens['device_id'])['revoked_at']);
        self::assertSame(200, self::refresh((string) $next['refresh_token'])->status, 'the connection goes on');
    }

    public function testAUsedUpRefreshTokenThatComesBackLaterEndsTheConnection(): void
    {
        $tokens = self::pair(self::PERSON);
        $next = self::refresh($tokens['refresh_token'])->json();
        self::helper('age-replaced', '120');
        $mails = count(self::helper('mails', self::PERSON . '@example.org'));

        self::assertRefreshRefused(self::refresh($tokens['refresh_token']));

        self::assertNotNull(self::device(self::PERSON, $tokens['device_id'])['revoked_at']);
        self::assertRefreshRefused(self::refresh((string) $next['refresh_token']));
        self::assertSame(401, self::me((string) $next['access_token'])->status);
        $subjects = [];
        for ($i = 0; $i < 30 && count($subjects) <= $mails; $i++) {
            usleep(100000);
            $subjects = self::helper('mails', self::PERSON . '@example.org');
        }
        self::assertSame('Verbindung der App beendet', end($subjects));
    }

    public function testAConnectionPastTheMaximumAgeCannotBeRefreshed(): void
    {
        $tokens = self::pair(self::PERSON);
        self::helper('config', 'APP_CONNECT_MAX_CONNECTION_DAYS', '30');
        self::assertSame(200, self::refresh($tokens['refresh_token'])->status, 'young enough');

        $young = self::pair(self::PERSON);
        self::helper('age-device', self::PERSON, (string) (31 * 86400));

        self::assertRefreshRefused(self::refresh($young['refresh_token']));
        self::assertNotNull(self::device(self::PERSON, $young['device_id'])['revoked_at']);
    }
}
