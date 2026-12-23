<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * Tokens of another OAuth2 client of the core, a web session and HTTP Basic
 * get nothing from the routes that need the app's token, and the plugin's
 * OAuth2 endpoints leave another client's tokens alone
 * (contract/route-access.md).
 */
final class ForeignClientTest extends E2ETestCase
{
    private const PERSON = 'e2e_password';
    private const CORE_TOKEN_ENDPOINT = 'dispatch.php/api/oauth2/token';

    private string $cookieJar = '';

    protected function setUp(): void
    {
        self::helper('config', 'APP_CONNECT_FEATURE_ICAL_KEY', 'true');
        self::helper('config', 'APP_CONNECT_FEATURE_WEB_LOGIN', 'true');
        $this->cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
        self::helper('end-devices', self::PERSON);
    }

    protected function tearDown(): void
    {
        @unlink($this->cookieJar);
        self::helper('end-devices', self::PERSON);
    }

    public function testAForeignTokenGetsNoKeyNoLinkAndNoDevice(): void
    {
        $bearer = 'Authorization: Bearer ' . $this->foreignTokens()['access_token'];
        $keyBefore = self::helper('ical-key', self::PERSON)['key'];
        $devicesBefore = count(self::helper('devices', self::PERSON));

        foreach ($this->routes() as [$method, $route, $body, $type]) {
            $answer = self::request($method, self::url($route), $body, array_merge([$bearer], $type));
            self::assertSame(403, $answer->status, $method . ' ' . $route . ' ' . $answer->body);
            self::assertSame('app-connect-wrong-client', $answer->json()['errors'][0]['code'] ?? null, $route);
        }

        self::assertSame($keyBefore, self::helper('ical-key', self::PERSON)['key'], 'no key created or reset');
        self::assertCount($devicesBefore, self::helper('devices', self::PERSON), 'no device registered');
    }

    public function testASessionAndHttpBasicGetNothingEither(): void
    {
        $basic = 'Authorization: Basic ' . base64_encode(self::PERSON . ':testing');
        foreach ($this->routes() as [$method, $route, $body, $type]) {
            if ($route !== 'jsonapi.php/v1/app-connect/web-login') {
                $withBasic = self::request($method, self::url($route), $body, array_merge([$basic], $type));
                self::assertSame(401, $withBasic->status, 'HTTP Basic: ' . $method . ' ' . $route . ' ' . $withBasic->body);
            }
            $withSession = self::request($method, self::url($route), $body, $type, $this->cookieJar);
            self::assertSame(401, $withSession->status, 'session: ' . $method . ' ' . $route . ' ' . $withSession->body);
            self::assertSame('app-connect-token-required', $withSession->json()['errors'][0]['code'] ?? null, $route);
        }
    }

    public function testThePluginEndpointsLeaveAForeignRefreshTokenAlone(): void
    {
        $tokens = $this->foreignTokens();
        $foreignId = (string) self::helper('foreign-client')['clientId'];

        self::assertRefreshRefused(self::refresh((string) $tokens['refresh_token']));
        self::assertOAuthError('invalid_client', self::request('POST', self::url('jsonapi.php/v1/app-connect/token'), [
            'grant_type' => 'refresh_token',
            'refresh_token' => (string) $tokens['refresh_token'],
            'client_id' => $foreignId,
        ]));
        $revoked = self::request('POST', self::url('jsonapi.php/v1/app-connect/revoke'), [
            'token' => (string) $tokens['refresh_token'],
            'client_id' => self::clientId(),
        ]);
        self::assertSame(200, $revoked->status, $revoked->body);

        $refreshed = self::request('POST', self::url(self::CORE_TOKEN_ENDPOINT), [
            'grant_type' => 'refresh_token',
            'refresh_token' => (string) $tokens['refresh_token'],
            'client_id' => $foreignId,
        ]);
        self::assertSame(200, $refreshed->status, 'the token still works at the core: ' . $refreshed->body);
    }

    /** @return array{access_token: string, refresh_token: string} */
    private function foreignTokens(): array
    {
        $client = self::helper('foreign-client');
        $answer = self::authorizationCode(
            $this->cookieJar,
            (string) $client['clientId'],
            (string) $client['redirectUri'],
            self::url(self::CORE_TOKEN_ENDPOINT)
        );
        self::assertSame(200, $answer->status, $answer->body);
        return $answer->json();
    }

    /** @return list<array{0: string, 1: string, 2: ?string, 3: list<string>}> method, route, body and content type */
    private function routes(): array
    {
        $json = ['Content-Type: application/json'];
        return [
            ['GET', 'jsonapi.php/v1/app-connect/me/ical-key', null, []],
            ['DELETE', 'jsonapi.php/v1/app-connect/me/ical-key', null, []],
            ['POST', 'jsonapi.php/v1/app-connect/web-login', '{}', $json],
            ['POST', 'jsonapi.php/v1/app-connect/devices', (string) json_encode(['data' => [
                'type' => 'app-connect-devices',
                'attributes' => ['device-id' => self::deviceId(), 'device-name' => 'E2E Fremd', 'platform' => 'ios'],
            ]]), ['Content-Type: application/vnd.api+json']],
        ];
    }
}
