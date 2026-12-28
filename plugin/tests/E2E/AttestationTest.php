<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App attestation at the running instance: off as before, the challenge
 * route, observe counting without refusing, enforce refusing without
 * using up codes. A valid attestation cannot be made here (it needs a real
 * device and the challenge); the verifiers are covered by unit tests and
 * the contract vectors.
 */
final class AttestationTest extends E2ETestCase
{
    private const MODE = 'APP_CONNECT_APP_ATTESTATION';
    private const PERSON = 'e2e_web';

    private string $cookieJar = '';

    protected function setUp(): void
    {
        self::helper('reset-limits');
        $this->cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
    }

    protected function tearDown(): void
    {
        self::helper('config', self::MODE, 'off');
        self::helper('reset-limits');
        self::helper('end-devices', self::AUTOR);
        self::helper('end-devices', self::PERSON);
        @unlink($this->cookieJar);
    }

    public function testOffBehavesAsBefore(): void
    {
        self::helper('config', self::MODE, 'off');

        self::assertArrayNotHasKey('attestation', self::discovery());
        $challenge = self::challenge();
        self::assertSame(404, $challenge->status, $challenge->body);
        self::assertSame('app-connect-attestation-off', $challenge->json()['errors'][0]['code'] ?? null);
        $tokens = self::pair(self::AUTOR);
        self::assertSame(200, self::refresh($tokens['refresh_token'])->status);
    }

    public function testTheDiscoveryAnnouncesTheChallengeRoute(): void
    {
        self::helper('config', self::MODE, 'observe');

        $block = self::discovery()['attestation'] ?? null;
        self::assertSame(['version' => 1, 'mode' => 'observe', 'challengeEndpoint' => self::url('jsonapi.php/v1/app-connect/attestation/challenge')], $block);

        $response = self::challenge();
        self::assertSame(201, $response->status, $response->body);
        self::assertSame('no-store', $response->header('Cache-Control'));
        $body = $response->json();
        self::assertSame(300, $body['expiresIn']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', (string) $body['challenge']);
        self::assertNotSame($body['challenge'], self::challenge()->json()['challenge']);
    }

    public function testTheChallengeRouteIsRateLimited(): void
    {
        self::helper('config', self::MODE, 'observe');

        for ($i = 0; $i < 300; $i++) {
            self::assertSame(201, self::challenge()->status);
        }
        $limited = self::challenge();
        self::assertSame(429, $limited->status, $limited->body);
        self::assertSame('app-connect-too-many-requests', $limited->json()['errors'][0]['code'] ?? null);
        self::assertSame('600', $limited->header('Retry-After'));
    }

    public function testObserveCountsAndRefusesNothing(): void
    {
        self::helper('config', self::MODE, 'observe');

        $tokens = self::pair(self::AUTOR);
        $invalid = self::request('POST', self::url('jsonapi.php/v1/app-connect/token'), self::pairing(self::AUTOR, [
            'attestation_format' => 'android-key',
            'attestation_challenge' => (string) self::challenge()->json()['challenge'],
            'attestation' => 'bm90LWEtY2VydGlmaWNhdGU.bm90LWEtcm9vdA',
        ]));
        self::assertSame(200, $invalid->status, $invalid->body);
        self::assertSame(200, self::refresh($tokens['refresh_token'])->status);

        $counted = self::attestationCounts();
        self::assertGreaterThanOrEqual(1, $counted['/app-connect/attestation/pairing/missing/none'] ?? 0);
        self::assertGreaterThanOrEqual(1, $counted['/app-connect/attestation/pairing/invalid/none'] ?? 0);
        self::assertGreaterThanOrEqual(1, $counted['/app-connect/attestation/refresh/missing/none'] ?? 0);
        self::assertNull(self::device(self::AUTOR, $tokens['device_id'])['attest_format']);
    }

    public function testEnforceRefusesWithoutUsingUpTheCode(): void
    {
        self::helper('config', self::MODE, 'observe');
        $earlier = self::pair(self::AUTOR);
        self::helper('config', self::MODE, 'enforce');
        self::assertSame('enforce', self::discovery()['attestation']['mode'] ?? null);

        $fields = self::pairing(self::AUTOR);
        $refused = self::request('POST', self::url('jsonapi.php/v1/app-connect/token'), $fields);
        self::assertSame(400, $refused->status, $refused->body);
        self::assertSame('app_connect_attestation_required', $refused->json()['error'] ?? null);

        $invalid = self::request('POST', self::url('jsonapi.php/v1/app-connect/token'), $fields + [
            'attestation_format' => 'apple-appattest',
            'attestation_challenge' => (string) self::challenge()->json()['challenge'],
            'attestation' => 'o2NmbXQ',
            'attestation_key_id' => 'a2V5',
        ]);
        self::assertSame(400, $invalid->status, $invalid->body);
        self::assertSame('app_connect_attestation_invalid', $invalid->json()['error'] ?? null);

        $refresh = self::refresh($earlier['refresh_token']);
        self::assertSame(400, $refresh->status, $refresh->body);
        self::assertSame('app_connect_attestation_required', $refresh->json()['error'] ?? null);

        self::helper('config', self::MODE, 'observe');
        $later = self::request('POST', self::url('jsonapi.php/v1/app-connect/token'), $fields);
        self::assertSame(200, $later->status, 'the refused code is still unused: ' . $later->body);
        self::assertSame(200, self::refresh($earlier['refresh_token'])->status, 'the refresh token is still valid');
    }

    public function testEnforceRefusesTheCodeExchangeWithoutUsingUpTheCode(): void
    {
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
        self::helper('config', self::MODE, 'enforce');

        $refused = self::browserSignIn($this->cookieJar);
        self::assertSame(400, $refused->status, $refused->body);
        self::assertSame('app_connect_attestation_required', $refused->json()['error'] ?? null);

        self::helper('config', self::MODE, 'observe');
        [$endpoint, $fields] = self::$lastExchange ?? ['', []];
        self::assertSame(200, self::request('POST', $endpoint, $fields)->status, 'the code is still unused');
    }

    public function testARefusedCodeExchangeUsesUpItsChallenge(): void
    {
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
        self::helper('config', self::MODE, 'enforce');
        $before = self::helper('open-challenges')['count'];
        $challenge = (string) self::challenge()->json()['challenge'];

        $refused = self::browserSignIn($this->cookieJar, [
            'attestation_format' => 'apple-appattest',
            'attestation_challenge' => $challenge,
            'attestation' => 'o2NmbXQ',
            'attestation_key_id' => 'a2V5',
        ]);

        self::assertSame('app_connect_attestation_invalid', $refused->json()['error'] ?? null, $refused->body);
        self::assertSame($before, self::helper('open-challenges')['count']);
    }

    public function testTheCodeExchangeConnectsTheDeviceItNames(): void
    {
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
        $deviceId = self::deviceId();

        $tokens = self::browserSignIn($this->cookieJar, [
            'device_id' => $deviceId,
            'device_name' => 'E2E Browser',
            'platform' => 'android',
        ]);
        self::assertSame(200, $tokens->status, $tokens->body);
        self::assertSame('browser', self::device(self::PERSON, $deviceId)['paired_via']);

        $again = self::request('POST', self::url('jsonapi.php/v1/app-connect/devices'), (string) json_encode(['data' => [
            'type' => 'app-connect-devices',
            'attributes' => ['device-id' => $deviceId, 'device-name' => 'E2E Browser', 'platform' => 'android'],
        ]]), ['Content-Type: application/vnd.api+json', 'Authorization: Bearer ' . $tokens->json()['access_token']]);
        self::assertSame(409, $again->status, $again->body);
        self::assertSame(200, self::refresh((string) $tokens->json()['refresh_token'])->status);
    }

    public function testTheCoreTokenEndpointRefusesTheCodeExchangeOfTheAppClient(): void
    {
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
        self::helper('config', self::MODE, 'enforce');
        $oauth = self::discovery()['oauth2'];

        $refused = self::authorizationCode(
            $this->cookieJar,
            (string) $oauth['clientId'],
            (string) ($oauth['redirectUri'] ?? $oauth['redirectUris'][0]),
            self::url('dispatch.php/api/oauth2/token')
        );
        self::assertSame(400, $refused->status, $refused->body);
        self::assertSame('invalid_grant', $refused->json()['error'] ?? null);
        self::assertStringNotContainsString('access_token', $refused->body);

        self::helper('config', self::MODE, 'off');
        [, $fields] = self::$lastExchange ?? ['', []];
        $later = self::request('POST', (string) $oauth['tokenEndpoint'], $fields);
        self::assertSame(200, $later->status, 'the code is still unused at the plugin: ' . $later->body);
    }

    /** The core finds the client by the number, however the request spells it. */
    #[DataProvider('spellings')]
    public function testNoSpellingOfTheClientIdPassesTheCoreTokenEndpoint(string $pattern): void
    {
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
        self::helper('config', self::MODE, 'enforce');
        $oauth = self::discovery()['oauth2'];

        $refused = self::authorizationCode(
            $this->cookieJar,
            sprintf($pattern, (string) $oauth['clientId']),
            (string) ($oauth['redirectUri'] ?? $oauth['redirectUris'][0]),
            self::url('dispatch.php/api/oauth2/token')
        );

        self::assertSame(400, $refused->status, $refused->body);
        self::assertStringNotContainsString('access_token', $refused->body);
    }

    /** @return iterable<string, array{string}> */
    public static function spellings(): iterable
    {
        yield 'leading zero' => ['0%s'];
        yield 'decimal' => ['%s.0'];
        yield 'leading space' => [' %s'];
        yield 'sign' => ['+%s'];
    }

    public function testEnforceRefusesARegistrationWithoutAnAttestedKey(): void
    {
        self::signInOnTheWeb(self::PERSON, $this->cookieJar);
        self::helper('config', self::MODE, 'observe');
        $tokens = self::browserSignIn($this->cookieJar);
        self::assertSame(200, $tokens->status, $tokens->body);

        self::helper('config', self::MODE, 'enforce');
        $refused = self::request('POST', self::url('jsonapi.php/v1/app-connect/devices'), (string) json_encode(['data' => [
            'type' => 'app-connect-devices',
            'attributes' => ['device-id' => self::deviceId(), 'device-name' => 'E2E Browser', 'platform' => 'android'],
        ]]), ['Content-Type: application/vnd.api+json', 'Authorization: Bearer ' . $tokens->json()['access_token']]);
        self::assertSame(403, $refused->status, $refused->body);
        self::assertSame('app-connect-attestation-required', $refused->json()['errors'][0]['code'] ?? null);
    }

    private static function challenge(): Response
    {
        return self::request('POST', self::url('jsonapi.php/v1/app-connect/attestation/challenge'));
    }

    /**
     * The fields of a pairing with a new code of $username.
     *
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private static function pairing(string $username, array $extra = []): array
    {
        return [
            'grant_type' => self::PAIRING_GRANT,
            'client_id' => self::clientId(),
            'code' => self::pairingCode($username),
            'device_id' => self::deviceId(),
            'device_name' => 'E2E phone',
            'platform' => 'android',
        ] + $extra;
    }

    /** @return array<string, int> today's attestation counts by label */
    private static function attestationCounts(): array
    {
        $counts = [];
        for ($i = 0; $i < 30; $i++) {
            $counts = [];
            foreach (self::helper('usage')['routes'] as $row) {
                if ($row['method'] === 'CHECK') {
                    $counts[(string) $row['route']] = ($counts[(string) $row['route']] ?? 0) + (int) $row['calls'];
                }
            }
            if (isset($counts['/app-connect/attestation/refresh/missing/none'])) {
                break;
            }
            usleep(100000);
        }
        return $counts;
    }
}
