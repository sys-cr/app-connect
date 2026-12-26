<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * An account kept out of the app stays out however the address is written,
 * and learns the reason at the token endpoint as well.
 */
final class AppAccessTest extends E2ETestCase
{
    private const BLOCKED = 'e2e_blocked';

    protected function tearDown(): void
    {
        self::helper('unblock', self::BLOCKED);
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
        self::helper('end-devices', self::ROOT);
    }

    public function testWithoutItsSettingsThePluginLetsNoTokenPass(): void
    {
        $tokens = self::pair('e2e_autor');
        self::helper('hide-settings', '1');
        try {
            $refused = self::me($tokens['access_token']);
        } finally {
            self::helper('hide-settings', '0');
        }
        self::assertSame(503, $refused->status, $refused->body);
        self::assertSame('app-connect-check-failed', $refused->json()['errors'][0]['code'] ?? null);
        self::assertSame(200, self::me($tokens['access_token'])->status);
        self::helper('end-devices', 'e2e_autor');
    }

    public function testNoSpellingOfTheAddressPassesTheGate(): void
    {
        $tokens = $this->rootTokensWithTheRoleKeptOut();
        foreach ([
            '/jsonapi.php/v1/users/me', '/jsonapi%2Ephp/v1/users/me', '/json%61pi.php/v1/users/me', '//jsonapi.php/v1/users/me',
            '/studip/jsonapi%2Ephp/v1/users/me', '/dispatch.php/../jsonapi.php/v1/users/me',
        ] as $address) {
            $answer = self::rawRequest('GET', $address, null, ['Authorization: Bearer ' . $tokens['access_token']]);
            self::assertSame(403, $answer->status, $address . ' ' . $answer->body);
            self::assertStringContainsString('app-connect-access-privileged', $answer->body, $address);
        }
    }

    public function testNoSpellingOfTheAddressRefreshesAtTheCoreEndpoint(): void
    {
        $tokens = $this->rootTokensWithTheRoleKeptOut();
        foreach ([
            '/dispatch.php/api/oauth2/token', '/dispatch%2Ephp/api/oauth2/token', '//dispatch.php/api/oauth2/token',
            '/dispatch.php/api/oauth2/%74oken', '/dispatch.php/api/oauth2/token/index', '/jsonapi.php/../dispatch.php/api/oauth2/token',
        ] as $address) {
            $answer = self::rawRequest('POST', $address, [
                'grant_type' => 'refresh_token',
                'client_id' => self::clientId(),
                'refresh_token' => $tokens['refresh_token'],
            ]);
            self::assertStringNotContainsString('access_token', $answer->body, $address);
            self::assertNotSame(200, $answer->status, $address);
        }
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        self::assertSame(200, self::refresh($tokens['refresh_token'])->status, 'the plugin endpoint still refreshes');
    }

    public function testTheTokenEndpointNamesThePrivilegedAccount(): void
    {
        $tokens = $this->rootTokensWithTheRoleKeptOut();
        $refused = self::refresh($tokens['refresh_token']);
        self::assertRefreshRefused($refused);
        self::assertSame('app-connect-access-privileged', $refused->json()['app_connect_code'] ?? null, $refused->body);

        $pairing = self::redeem(self::pairingCode(self::ROOT), self::deviceId());
        self::assertOAuthError('invalid_grant', $pairing);
        self::assertSame('app-connect-access-privileged', $pairing->json()['app_connect_code'] ?? null, $pairing->body);
    }

    public function testTheTokenEndpointNamesTheBlockEvenForARevokedToken(): void
    {
        $tokens = self::pair(self::BLOCKED);
        self::helper('end-devices', self::BLOCKED);
        self::assertArrayNotHasKey('app_connect_code', self::refresh($tokens['refresh_token'])->json(), 'a removed device is no refused account');

        self::helper('block', self::BLOCKED);
        $refused = self::refresh($tokens['refresh_token']);
        self::assertRefreshRefused($refused);
        self::assertSame('app-connect-access-blocked', $refused->json()['app_connect_code'] ?? null, $refused->body);
        self::assertArrayNotHasKey('app_connect_code', self::refresh('not-a-token')->json(), 'only for a genuine token');
        self::assertArrayNotHasKey('app_connect_code', self::redeem('AAAA-AAAA', self::deviceId())->json(), 'only for a genuine code');
    }

    /** The core asks a client with a secret for no code challenge; the plugin's endpoint insists on PKCE. */
    public function testACodeRequestedWithoutPkceGivesNoTokens(): void
    {
        $cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        try {
            self::signInOnTheWeb(self::AUTOR, $cookieJar);
            $oauth = self::discovery()['oauth2'];
            $withVerifier = self::authorizationCode(
                $cookieJar,
                (string) $oauth['clientId'],
                (string) ($oauth['redirectUri'] ?? $oauth['redirectUris'][0]),
                (string) $oauth['tokenEndpoint'],
                [],
                false
            );
            self::assertOAuthError('invalid_request', $withVerifier);
            $exchange = self::$lastExchange[1];
            unset($exchange['code_verifier']);
            self::assertOAuthError('invalid_request', self::request('POST', (string) $oauth['tokenEndpoint'], $exchange));
        } finally {
            @unlink($cookieJar);
            self::helper('end-devices', self::AUTOR);
        }
    }

    public function testTheBrowserSignInGivesTokensOnlyToAnAccountThatMayUseTheApp(): void
    {
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        $cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        try {
            self::signInAsRoot($cookieJar);
            $signedIn = $this->browserSignIn($cookieJar);
            self::assertSame(200, $signedIn->status, $signedIn->body);
            self::assertSame(200, self::me((string) $signedIn->json()['access_token'])->status);
            self::assertNotSame('', (string) $signedIn->json()['refresh_token']);

            self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
            $refused = $this->browserSignIn($cookieJar);
            self::assertOAuthError('invalid_grant', $refused);
            self::assertSame('app-connect-access-privileged', $refused->json()['app_connect_code'] ?? null, $refused->body);
        } finally {
            @unlink($cookieJar);
        }
    }

    public function testRefusedRequestsAreCountedWithTheirReason(): void
    {
        $tokens = $this->rootTokensWithTheRoleKeptOut();
        self::me($tokens['access_token']);
        self::refresh('not-a-token');
        $expected = ['403 app-connect-access-privileged', '401 oauth-invalid-request'];
        $counted = [];
        for ($i = 0; $i < 30 && array_diff($expected, $counted) !== []; $i++) {
            usleep(100000);
            $counted = array_map(
                static fn (array $row): string => $row['status'] . ' ' . $row['reason'],
                self::helper('breakdown')['rows']
            );
        }
        self::assertSame([], array_values(array_diff($expected, $counted)));
    }

    /** @return array{access_token: string, refresh_token: string, device_id: string} */
    private function rootTokensWithTheRoleKeptOut(): array
    {
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        $tokens = self::pair(self::ROOT);
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
        return $tokens;
    }

    /**
     * A request with exactly this address on the wire.
     *
     * @param array<string, string>|null $body
     * @param list<string> $headers
     */
    private static function rawRequest(string $method, string $address, ?array $body = null, array $headers = []): Response
    {
        $curl = curl_init(rtrim((string) getenv('APP_CONNECT_E2E_URL'), '/') . $address);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_PATH_AS_IS => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
        ] + ($body !== null ? [CURLOPT_POSTFIELDS => http_build_query($body)] : []));
        $answer = (string) curl_exec($curl);
        return new Response((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), [], $answer);
    }
}
