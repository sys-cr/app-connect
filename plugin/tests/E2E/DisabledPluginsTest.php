<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * The core lets a visitor without a sign-in switch every plugin off for their
 * own session (`disable_plugins`). The app client gets no token from the core
 * then either, and a locked account is out at once.
 */
final class DisabledPluginsTest extends E2ETestCase
{
    private const PERSON = 'e2e_password';
    private const CORE_TOKEN_ENDPOINT = 'dispatch.php/api/oauth2/token';

    private string $withoutPlugins = '';
    private string $signedIn = '';

    protected function setUp(): void
    {
        $this->withoutPlugins = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        $this->signedIn = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        self::request('GET', self::url('dispatch.php/login?disable_plugins=1'), null, [], $this->withoutPlugins);
        $discovery = self::request(
            'GET',
            self::url('jsonapi.php/v1/app-connect/discovery'),
            null,
            [],
            $this->withoutPlugins
        );
        self::assertSame(404, $discovery->status, 'the plugin is off in this session');
    }

    protected function tearDown(): void
    {
        @unlink($this->withoutPlugins);
        @unlink($this->signedIn);
        self::helper('lock', self::PERSON, '0');
        self::helper('end-devices', self::PERSON);
    }

    public function testTheCoreExchangesNoCodeOfTheApp(): void
    {
        self::signInOnTheWeb(self::PERSON, $this->signedIn);
        $oauth = self::discovery()['oauth2'];
        $refused = self::authorizationCode(
            $this->signedIn,
            (string) $oauth['clientId'],
            (string) ($oauth['redirectUri'] ?? $oauth['redirectUris'][0]),
            self::url(self::CORE_TOKEN_ENDPOINT)
        );
        self::assertSame(400, $refused->status, 'with the plugin on, the core refuses and leaves the code unused');

        $atTheCore = self::request(
            'POST',
            self::url(self::CORE_TOKEN_ENDPOINT),
            self::$lastExchange[1],
            [],
            $this->withoutPlugins
        );
        self::assertNoTokens($atTheCore);

        $atThePlugin = self::request('POST', (string) $oauth['tokenEndpoint'], self::$lastExchange[1]);
        self::assertSame(200, $atThePlugin->status, 'the code still works at the plugin: ' . $atThePlugin->body);
    }

    public function testTheCoreRefreshesNoTokenOfTheApp(): void
    {
        $tokens = self::pair(self::PERSON);

        self::assertNoTokens($this->refreshAtTheCore($tokens['refresh_token']));
        self::assertSame(200, self::refresh($tokens['refresh_token'])->status, 'the refresh token stays usable at the plugin');
    }

    public function testALockedAccountIsOutAtOnce(): void
    {
        $tokens = self::pair(self::PERSON);
        self::helper('lock', self::PERSON);

        $answer = self::request('GET', self::url('jsonapi.php/v1/users/me'), null, [
            'Authorization: Bearer ' . $tokens['access_token'],
        ], $this->withoutPlugins);

        self::assertSame(401, $answer->status, $answer->body);
    }

    public function testAnUpdateClosesTheCoreAndKeepsTheConnections(): void
    {
        self::assertFalse(self::helper('client-as-before')['confidential']);
        $tokens = self::pair(self::PERSON);

        self::assertTrue(self::helper('migrate-client')['confidential']);

        self::assertNoTokens($this->refreshAtTheCore($tokens['refresh_token']));
        self::assertSame(200, self::me($tokens['access_token'])->status);
        self::assertSame(200, self::refresh($tokens['refresh_token'])->status);
    }

    public function testTheCleanupEndsTheConnectionsOfAnAccountLockedWithoutThePlugin(): void
    {
        $tokens = self::pair(self::PERSON);
        self::helper('without-hooks', 'lock', self::PERSON);

        self::assertStringStartsWith('1 changes', (string) self::helper('cleanup')['result']);

        self::assertNotNull(self::device(self::PERSON, $tokens['device_id'])['revoked_at']);
        self::assertStringStartsWith('0 changes', (string) self::helper('cleanup')['result']);
    }

    public function testSwitchingOffWithoutThePluginStillEndsEveryConnection(): void
    {
        $tokens = self::pair(self::PERSON);
        self::helper('without-hooks', 'switch', '0');
        try {
            $refused = self::me($tokens['access_token']);
            self::assertSame(401, $refused->status, $refused->body);
            self::assertStringContainsString('app-connect-disabled', $refused->body);
            self::helper('cleanup');
        } finally {
            self::helper('config', 'APP_CONNECT_ENABLED', 'true');
        }
        self::assertNotNull(self::device(self::PERSON, $tokens['device_id'])['revoked_at']);
        self::assertSame(401, self::me($tokens['access_token'])->status, 'switching on brings no old token back');
        self::assertRefreshRefused(self::refresh($tokens['refresh_token']));
    }

    private function refreshAtTheCore(string $refreshToken): Response
    {
        return self::request('POST', self::url(self::CORE_TOKEN_ENDPOINT), [
            'grant_type' => 'refresh_token',
            'client_id' => self::clientId(),
            'refresh_token' => $refreshToken,
        ], [], $this->withoutPlugins);
    }

    /** The core turns its own refusal of a client into an error page, not into an OAuth2 error. */
    private static function assertNoTokens(Response $response): void
    {
        self::assertGreaterThanOrEqual(400, $response->status, $response->body);
        self::assertStringContainsString('Client authentication failed', $response->body);
        self::assertStringNotContainsString('access_token', $response->body);
    }
}
