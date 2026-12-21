<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * "Stud.App Verbindung" for root: the operator's notice, the pairing code
 * and the end of connections while the role is kept out of the app.
 */
final class ConnectPageTest extends E2ETestCase
{
    private string $cookieJar = '';

    protected function setUp(): void
    {
        $this->cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        // Every sign-in of root uses up one of the pairing codes of the hour.
        self::helper('reset-limits');
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        self::signInAsRoot($this->cookieJar);
    }

    protected function tearDown(): void
    {
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
        @unlink($this->cookieJar);
    }

    public function testTheConfiguredDisclaimerShowsOnThePage(): void
    {
        self::assertStringContainsString('app-connect wurde von Bodo Steffen', $this->page()->body, 'the notice in the help bar');
        $notice = 'Die Stud.App ist eine Drittanwendung und keine Einrichtung der Hochschule.';
        self::assertStringNotContainsString($notice, $this->page()->body, 'no notice without configuration');
        self::helper('config', 'APP_CONNECT_DISCLAIMER', $notice);
        try {
            self::assertStringContainsString($notice, $this->page()->body);
        } finally {
            self::helper('config', 'APP_CONNECT_DISCLAIMER', '');
        }
    }

    public function testTheEnglishDisclaimerNeedsTheGermanOneAsInTheApp(): void
    {
        self::helper('config', 'APP_CONNECT_DISCLAIMER_EN', 'A third-party application.');
        try {
            self::assertStringNotContainsString('A third-party application.', $this->page()->body);
            self::assertArrayNotHasKey('disclaimer', self::discovery()['instance']);
        } finally {
            self::helper('config', 'APP_CONNECT_DISCLAIMER_EN', '');
        }
    }

    public function testRootEndsRemainingConnectionsWhileTheRoleIsKeptOut(): void
    {
        $tokens = self::pair(self::ROOT);
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');

        $page = $this->page();
        self::assertStringContainsString('Geräte, die noch verbunden sind, können Sie hier entfernen.', $page->body);
        self::assertStringNotContainsString('QR-Code erzeugen', $page->body, 'no new connection');
        $created = self::request('POST', self::url('plugins.php/appconnect/connect/create_code'), [
            'security_token' => $page->csrfToken(),
            'create' => '',
        ], [], $this->cookieJar);
        self::assertSame(302, $created->status, 'the action is refused as well');

        $id = self::device(self::ROOT, $tokens['device_id'])['id'];
        $removed = self::request('POST', self::url('plugins.php/appconnect/connect/remove/' . $id), [
            'security_token' => $page->csrfToken(),
            'remove' => '',
        ], [], $this->cookieJar);
        self::assertSame(302, $removed->status, $removed->body);
        self::assertNotNull(self::device(self::ROOT, $tokens['device_id'])['revoked_at']);

        self::helper('end-devices', self::ROOT);
        $denied = self::request('GET', self::url('plugins.php/appconnect/connect'), null, [], $this->cookieJar);
        self::assertSame(403, $denied->status, 'nothing left to end');
    }

    public function testANewCodeCountsDownFromTheController(): void
    {
        $created = self::request('POST', self::url('plugins.php/appconnect/connect/create_code'), [
            'security_token' => $this->page()->csrfToken(),
            'create' => '',
        ], [], $this->cookieJar);

        self::assertSame(200, $created->status, $created->body);
        self::assertMatchesRegularExpression('/data-expires-in="(29\d|300)"/', $created->body);
        self::assertStringContainsString('data-text-waiting="Wartet auf die App … noch %s"', $created->body);
        self::assertMatchesRegularExpression('~<script defer="" src="[^"]+/assets/js/connect\.js\?v=[^"]+">~', $created->body);
        self::assertDoesNotMatchRegularExpression('~<script>\s*\(function~', $created->body, 'no inline script of the plugin');
    }

    private function page(): Response
    {
        $page = self::request('GET', self::url('plugins.php/appconnect/connect'), null, [], $this->cookieJar);
        self::assertSame(200, $page->status, (string) $page->header('Location'));
        return $page;
    }
}
