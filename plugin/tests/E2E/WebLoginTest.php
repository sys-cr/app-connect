<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * The web login from the app in a browser session (a cookie jar): the link,
 * the confirmation, the session it opens, and the refusal for root unless
 * APP_CONNECT_WEB_LOGIN_PRIVILEGED is on. With that session the profile page
 * makes a QR code whose address carries the base path, and its code
 * connects a device.
 */
final class WebLoginTest extends E2ETestCase
{
    /** An account of its own: the profile page allows ten codes per hour. */
    private const WEB = 'e2e_web';

    /** Its own account, so its wrong passwords and codes leave the other tests alone. */
    private const PASSWORD = 'e2e_password';

    private string $cookieJar = '';

    protected function setUp(): void
    {
        $this->cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
    }

    protected function tearDown(): void
    {
        @unlink($this->cookieJar);
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
    }

    public function testTheLinkSignsInBelowTheBasePathAndTheQrCodeThereConnectsADevice(): void
    {
        $tokens = self::pair(self::WEB, self::BELOW);

        $confirm = $this->openLink($tokens['access_token'], self::BELOW);
        self::assertStringContainsString('anmelden?', $confirm->body, 'the confirmation "Als … anmelden?"');
        self::assertStringContainsString(self::WEB, $confirm->body);

        $signedIn = $this->post(self::url('plugins.php/appconnect/web/confirm', self::BELOW), [
            'security_token' => $confirm->csrfToken(),
            'confirm' => '',
        ]);
        self::assertSame(303, $signedIn->status, $signedIn->body);

        $profile = self::request('GET', self::url('plugins.php/appconnect/connect', self::BELOW), null, [], $this->cookieJar);
        self::assertSame(200, $profile->status, 'the session of the web login opens the profile page');
        $created = $this->post(self::url('plugins.php/appconnect/connect/create_code', self::BELOW), [
            'security_token' => $profile->csrfToken(),
            'create' => '',
        ]);
        self::assertSame(200, $created->status, 'a new code, not the redirect after too many codes');
        $landing = preg_quote(self::url('plugins.php/appconnect/get', self::BELOW), '~');
        self::assertMatchesRegularExpression('~<code class="qr hide-text">' . $landing . '#p=([0-9A-Z]{26})</code>~', $created->body);
        preg_match('~#p=([0-9A-Z]{26})</code>~', $created->body, $match);

        $redeemed = self::redeem($match[1], self::deviceId(), self::BELOW);
        self::assertSame(200, $redeemed->status, $redeemed->body);
    }

    public function testRootGetsNoWebLoginUnlessPrivilegedAccountsAreAllowed(): void
    {
        // With privileged accounts allowed, root pairs and the web login works.
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        $tokens = self::pair(self::ROOT);
        $allowed = $this->openLink($tokens['access_token']);
        self::assertStringContainsString('anmelden?', $allowed->body);

        // Switched off, the root token no longer reaches the web-login route
        // either: the request gate refuses it like any other call (#60).
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
        $refused = self::request('POST', self::url('jsonapi.php/v1/app-connect/web-login'), '{}', [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $tokens['access_token'],
        ]);
        self::assertSame(403, $refused->status, $refused->body);
        self::assertSame('app-connect-access-privileged', $refused->json()['errors'][0]['code']);
    }

    public function testRootCannotPairOrOpenTheProfileUnlessPrivilegedAccountsAreAllowed(): void
    {
        // Switch off (the default): a root pairing code is refused at the token
        // endpoint, so no device connects (#60).
        $refused = self::redeem(self::pairingCode(self::ROOT), self::deviceId());
        self::assertOAuthError('invalid_grant', $refused);

        // And the profile entry's page is denied for root: no QR, no code.
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        $cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        try {
            self::signInAsRoot($cookieJar);
            self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
            self::helper('end-devices', self::ROOT);
            $denied = self::request('GET', self::url('plugins.php/appconnect/connect'), null, [], $cookieJar);
            self::assertSame(403, $denied->status, $denied->body);
        } finally {
            @unlink($cookieJar);
        }
    }

    public function testAPairedRootLosesAppAccessWhenPrivilegedAccountsAreTurnedOff(): void
    {
        // Pair root while privileged accounts are allowed; the token reaches the API.
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        $tokens = self::pair(self::ROOT);
        self::assertSame(200, self::me($tokens['access_token'])->status);

        // Turn it off: the existing token is refused at the JSON:API, the refresh fails (#60).
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
        $refused = self::me($tokens['access_token']);
        self::assertSame(403, $refused->status, $refused->body);
        self::assertSame('app-connect-access-privileged', $refused->json()['errors'][0]['code']);
        self::assertRefreshRefused(self::refresh($tokens['refresh_token']));

        // Reversible: back on, the same tokens work again, so the refusal did not revoke them.
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        self::assertSame(200, self::me($tokens['access_token'])->status, 'the token was refused, not revoked');
        self::assertSame(200, self::refresh($tokens['refresh_token'])->status, 'the refresh works again');
    }

    public function testAWebLoginNeedsTheTokenOfTheApp(): void
    {
        $response = self::request('POST', self::url('jsonapi.php/v1/app-connect/web-login'), '{}', [
            'Content-Type: application/json',
            'Authorization: Bearer not-a-token',
        ]);

        self::assertSame(401, $response->status, $response->body);
    }

    public function testWrongPasswordsWithASessionAreLimitedPerPerson(): void
    {
        // A web session of the person, as someone at an unlocked computer
        // would have. With a session the core does not look at HTTP Basic.
        $confirm = $this->openLink(self::pair(self::PASSWORD)['access_token']);
        $signedIn = $this->post(self::url('plugins.php/appconnect/web/confirm'), [
            'security_token' => $confirm->csrfToken(),
            'confirm' => '',
        ]);
        self::assertSame(303, $signedIn->status, $signedIn->body);
        $basic = fn (string $password): Response => self::request(
            'POST',
            self::url('jsonapi.php/v1/app-connect/web-login'),
            '{}',
            ['Content-Type: application/json', 'Authorization: Basic ' . base64_encode(self::PASSWORD . ':' . $password)],
            $this->cookieJar
        );

        for ($i = 0; $i < 5; $i++) {
            $refused = $basic('wrong-' . $i);
            self::assertSame(401, $refused->status, $refused->body);
            self::assertSame('app-connect-token-required', $refused->json()['errors'][0]['code'] ?? null, 'refused by the plugin');
        }
        $limited = $basic('testing');

        self::assertSame(429, $limited->status, $limited->body);
        self::assertSame('app-connect-too-many-requests', $limited->json()['errors'][0]['code'] ?? null);
        self::assertSame('900', $limited->headers['retry-after'] ?? null);

        self::helper('reset-limits');
        self::assertSame(201, $basic('testing')->status, 'the right password works once the window is over');
    }

    /**
     * Asks for a link with the access token and opens it like the browser:
     * the page, then the ticket from the fragment posted to redeem.
     */
    private function openLink(string $accessToken, string $basePath = ''): Response
    {
        $link = self::request('POST', self::url('jsonapi.php/v1/app-connect/web-login', $basePath), '{}', [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $accessToken,
        ]);
        self::assertSame(201, $link->status, $link->body);
        $url = (string) $link->json()['data']['url'];
        self::assertStringStartsWith(self::url('plugins.php/appconnect/web/enter#', $basePath), $url);
        [$page, $ticket] = explode('#', $url, 2);

        $enter = self::request('GET', $page, null, [], $this->cookieJar);
        self::assertSame(200, $enter->status);

        $redeem = $this->post(self::url('plugins.php/appconnect/web/redeem', $basePath), [
            'security_token' => $enter->csrfToken(),
            'ticket' => $ticket,
            'redeem' => '',
        ]);
        self::assertSame(200, $redeem->status, $redeem->body);
        return $redeem;
    }

    /** @param array<string, string> $form */
    private function post(string $url, array $form): Response
    {
        return self::request('POST', $url, $form, [], $this->cookieJar);
    }
}
