<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * A browser sign-in that registers no device gets nothing beyond its token
 * and ends with the token's hour; the person gets a mail.
 */
final class UnregisteredSignInTest extends E2ETestCase
{
    private const PERSON = 'e2e_web';

    private string $cookieJar = '';

    protected function setUp(): void
    {
        self::helper('config', 'APP_CONNECT_FEATURE_ICAL_KEY', 'true');
        $this->cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
    }

    protected function tearDown(): void
    {
        @unlink($this->cookieJar);
        self::helper('end-devices', self::PERSON);
    }

    public function testWithoutADeviceThereIsNoWebLoginNoCalendarKeyAndNoRefresh(): void
    {
        $tokens = self::browserSignIn($this->cookieJar)->json();
        $bearer = 'Authorization: Bearer ' . $tokens['access_token'];
        self::assertSame(200, self::me((string) $tokens['access_token'])->status, 'the token itself works');

        $link = self::request('POST', self::url('jsonapi.php/v1/app-connect/web-login'), '{}', ['Content-Type: application/json', $bearer]);
        self::assertSame(403, $link->status, $link->body);
        self::assertSame('app-connect-device-required', $link->json()['errors'][0]['code'] ?? null);
        $key = self::request('GET', self::url('jsonapi.php/v1/app-connect/me/ical-key'), null, [$bearer]);
        self::assertSame(403, $key->status, $key->body);
        self::assertSame('app-connect-device-required', $key->json()['errors'][0]['code'] ?? null);

        $mails = count(self::helper('mails', self::PERSON . '@example.org'));
        self::assertRefreshRefused(self::refresh((string) $tokens['refresh_token']));
        self::assertNotSame(200, self::me((string) $tokens['access_token'])->status, 'the sign-in is revoked');
        $subjects = [];
        for ($i = 0; $i < 30 && count($subjects) <= $mails; $i++) {
            usleep(100000);
            $subjects = self::helper('mails', self::PERSON . '@example.org');
        }
        self::assertSame('Anmeldung der App beendet', end($subjects));
    }

    public function testARegisteredDeviceKeepsAllOfIt(): void
    {
        $tokens = self::browserSignIn($this->cookieJar)->json();
        $bearer = 'Authorization: Bearer ' . $tokens['access_token'];
        $registered = self::request('POST', self::url('jsonapi.php/v1/app-connect/devices'), (string) json_encode(['data' => [
            'type' => 'app-connect-devices',
            'attributes' => ['device-id' => self::deviceId(), 'device-name' => 'E2E Browser', 'platform' => 'ios'],
        ]]), ['Content-Type: application/vnd.api+json', $bearer]);
        self::assertSame(201, $registered->status, $registered->body);

        $link = self::request('POST', self::url('jsonapi.php/v1/app-connect/web-login'), '{}', ['Content-Type: application/json', $bearer]);
        self::assertSame(201, $link->status, $link->body);
        $key = self::request('GET', self::url('jsonapi.php/v1/app-connect/me/ical-key'), null, [$bearer]);
        self::assertSame(200, $key->status, $key->body);
        self::assertSame(200, self::refresh((string) $tokens['refresh_token'])->status);
    }

    public function testRegisteringTheSameSignInTwiceAtOnceConnectsItOnce(): void
    {
        $tokens = self::browserSignIn($this->cookieJar)->json();
        $body = (string) json_encode(['data' => [
            'type' => 'app-connect-devices',
            'attributes' => ['device-id' => self::deviceId(), 'device-name' => 'E2E Browser', 'platform' => 'ios'],
        ]]);

        $statuses = self::atOnce(6, 'jsonapi.php/v1/app-connect/devices', $body, [
            'Content-Type: application/vnd.api+json',
            'Authorization: Bearer ' . $tokens['access_token'],
        ]);

        sort($statuses);
        self::assertSame([201, 409, 409, 409, 409, 409], $statuses);
        self::assertSame(200, self::refresh((string) $tokens['refresh_token'])->status, 'the sign-in goes on');
    }

    /**
     * Sends the same POST $count times at once.
     *
     * @param list<string> $headers
     * @return list<int> the status codes
     */
    private static function atOnce(int $count, string $path, string $body, array $headers): array
    {
        $multi = curl_multi_init();
        $requests = [];
        for ($i = 0; $i < $count; $i++) {
            $request = curl_init(self::url($path));
            curl_setopt_array($request, [
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
            ]);
            curl_multi_add_handle($multi, $request);
            $requests[] = $request;
        }
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running > 0);
        return array_map(static fn (\CurlHandle $request): int => (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE), $requests);
    }
}
