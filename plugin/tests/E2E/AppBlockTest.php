<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * Admin → System → "Stud.App": root blocks a person for the app, from the
 * block list or the person's admin page, and lifts the block again; Stud.IP
 * in the browser stays open to them.
 */
final class AppBlockTest extends E2ETestCase
{
    private const BLOCKED = 'e2e_blocked';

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
        self::helper('unblock', self::BLOCKED);
    }

    protected function tearDown(): void
    {
        self::helper('unblock', self::BLOCKED);
    }

    public function testBlockingFromTheListEndsTheAppAndUnblockingLetsItConnectAgain(): void
    {
        $tokens = self::pair(self::BLOCKED);
        $key = self::request('GET', self::url('jsonapi.php/v1/app-connect/me/ical-key'), null, ['Authorization: Bearer ' . $tokens['access_token']]);
        self::assertSame(200, $key->status, $key->body);
        self::assertNotSame('', self::helper('ical-key', self::BLOCKED)['key']);
        $list = self::request('GET', self::url('plugins.php/appconnect/manage/blocked'), null, [], $this->cookieJar);
        self::assertSame(200, $list->status);
        self::assertStringContainsString('Niemand ist für die App gesperrt.', $list->body);

        $blocked = self::request('POST', self::url('plugins.php/appconnect/manage/block'), [
            'security_token' => $list->csrfToken(),
            'user_id' => $this->userId(),
        ], [], $this->cookieJar);
        self::assertSame(302, $blocked->status, $blocked->body);

        self::assertSame(403, self::me($tokens['access_token'])->status, 'the token no longer reaches the core API');
        self::assertRefreshRefused(self::refresh($tokens['refresh_token']));
        self::assertOAuthError('invalid_grant', self::redeem(self::pairingCode(self::BLOCKED), self::deviceId()));
        self::assertNotNull(self::device(self::BLOCKED, $tokens['device_id'])['revoked_at'], 'the device is removed');
        self::assertSame('', self::helper('ical-key', self::BLOCKED)['key'], 'the calendar key the app read is reset');
        $page = self::request('GET', self::url('dispatch.php/calendar/calendar/publish'), null, [], $this->cookieJar);
        self::assertSame(200, $page->status, 'the page the mail names to reset the key');

        $list = self::request('GET', self::url('plugins.php/appconnect/manage/blocked'), null, [], $this->cookieJar);
        self::assertStringContainsString('Berta Gesperrt', $list->body);
        $unblocked = self::request('POST', self::url('plugins.php/appconnect/manage/unblock/' . $this->userId()), [
            'security_token' => $list->csrfToken(),
        ], [], $this->cookieJar);
        self::assertSame(302, $unblocked->status, $unblocked->body);
        self::assertSame(200, self::me(self::pair(self::BLOCKED)['access_token'])->status, 'connects again');
    }

    public function testATokenOfABlockedPersonIsRefusedAndRevokedAtTheCoreApi(): void
    {
        $tokens = self::pair(self::BLOCKED);
        self::helper('block', self::BLOCKED);

        $refused = self::me($tokens['access_token']);
        self::assertSame(403, $refused->status, $refused->body);
        self::assertSame('app-connect-access-blocked', $refused->json()['errors'][0]['code']);
        self::helper('unblock', self::BLOCKED);
        self::assertSame(401, self::me($tokens['access_token'])->status, 'the refused token stays revoked');
    }

    public function testThePersonsAdminPageOffersBlockingAndUnblocking(): void
    {
        $adminPage = self::url('dispatch.php/admin/user/edit/' . $this->userId());
        $page = self::request('GET', $adminPage, null, [], $this->cookieJar);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Für die Stud.App sperren', $page->body);

        $blocked = self::request('POST', self::url('plugins.php/appconnect/manage/block'), [
            'security_token' => $page->csrfToken(),
            'user_id' => $this->userId(),
            'return' => 'user',
        ], [], $this->cookieJar);
        self::assertSame(302, $blocked->status, $blocked->body);
        self::assertStringContainsString('admin/user/edit/' . $this->userId(), (string) $blocked->header('Location'));

        $page = self::request('GET', $adminPage, null, [], $this->cookieJar);
        self::assertStringContainsString('Stud.App-Sperre aufheben', $page->body);
        self::assertStringNotContainsString('Für die Stud.App sperren', $page->body);
    }

    private function userId(): string
    {
        return (string) self::helper('user-id', self::BLOCKED)['id'];
    }
}
