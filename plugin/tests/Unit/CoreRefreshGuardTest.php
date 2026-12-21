<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\OAuth2\CoreRefreshGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The app client refreshes only at the plugin's endpoint. */
final class CoreRefreshGuardTest extends TestCase
{
    private const APP = 'app-client';
    private const SCRIPT = '/var/www/studip/public/dispatch.php';
    private const JSONAPI = '/var/www/studip/public/jsonapi.php';

    public function testARefreshOfTheAppClientAtTheCoreEndpointIsRefused(): void
    {
        self::assertTrue(CoreRefreshGuard::refuses('POST', false, 'refresh_token', [self::APP, null], self::APP));
        self::assertTrue(CoreRefreshGuard::refuses('post', false, 'refresh_token', [null, self::APP], self::APP));
    }

    public function testEverythingElsePasses(): void
    {
        // Other clients, other grants, the plugin's endpoint, other methods.
        self::assertFalse(CoreRefreshGuard::refuses('POST', false, 'refresh_token', ['other', null], self::APP));
        self::assertFalse(CoreRefreshGuard::refuses('POST', false, 'authorization_code', [self::APP, null], self::APP));
        self::assertFalse(CoreRefreshGuard::refuses('POST', true, 'refresh_token', [self::APP, null], self::APP));
        self::assertFalse(CoreRefreshGuard::refuses('GET', false, 'refresh_token', [self::APP, null], self::APP));
        // No app client yet.
        self::assertFalse(CoreRefreshGuard::refuses('POST', false, 'refresh_token', [self::APP, null], null));
    }

    /** @return iterable<string, array{array<string, string>, array<string, string>}> */
    public static function refreshesOfTheAppClient(): iterable
    {
        $server = ['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT];
        $basic = 'Basic ' . base64_encode(self::APP . ':');
        yield 'client_id in the body' => [$server, ['grant_type' => 'refresh_token', 'client_id' => self::APP]];
        yield 'PHP_AUTH_USER (mod_php)' => [$server + ['PHP_AUTH_USER' => self::APP], ['grant_type' => 'refresh_token']];
        yield 'HTTP_AUTHORIZATION (FastCGI)' => [$server + ['HTTP_AUTHORIZATION' => $basic], ['grant_type' => 'refresh_token']];
        yield 'REDIRECT_HTTP_AUTHORIZATION (rewrite)' => [$server + ['REDIRECT_HTTP_AUTHORIZATION' => $basic], ['grant_type' => 'refresh_token']];
        yield 'with a secret' => [$server + ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode(self::APP . ':s:e')], ['grant_type' => 'refresh_token']];
        yield 'lower-case scheme' => [$server + ['HTTP_AUTHORIZATION' => 'basic ' . base64_encode(self::APP . ':')], ['grant_type' => 'refresh_token']];
        yield 'another client in the body' => [$server + ['HTTP_AUTHORIZATION' => $basic], ['grant_type' => 'refresh_token', 'client_id' => 'other']];
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $post
     */
    #[DataProvider('refreshesOfTheAppClient')]
    public function testTheCheckFindsTheAppClientWhereverLeagueFindsIt(array $server, array $post): void
    {
        self::assertTrue(CoreRefreshGuard::check($server, $post, static fn (): string => self::APP));
    }

    /** The address has many spellings; only the script the server runs counts. */
    public function testNoSpellingOfTheAddressPassesTheCheck(): void
    {
        $post = ['grant_type' => 'refresh_token', 'client_id' => self::APP];
        foreach ([
            '/dispatch.php/api/oauth2/token', '/dispatch%2Ephp/api/oauth2/token', '//dispatch.php/api/oauth2/token',
            '/dispatch.php/api/oauth2/%74oken', '/dispatch.php/api/oauth2/token/index', '/jsonapi.php/../dispatch.php/api/oauth2/token',
        ] as $uri) {
            $server = ['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT, 'REQUEST_URI' => $uri];
            self::assertTrue(CoreRefreshGuard::check($server, $post, static fn (): string => self::APP), $uri);
        }
    }

    public function testTheCheckLetsOtherRequestsThrough(): void
    {
        $server = ['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT];
        $app = static fn (): string => self::APP;
        $other = 'Basic ' . base64_encode('other:');

        self::assertFalse(CoreRefreshGuard::check($server + ['HTTP_AUTHORIZATION' => $other], ['grant_type' => 'refresh_token'], $app));
        self::assertFalse(CoreRefreshGuard::check($server + ['HTTP_AUTHORIZATION' => 'Bearer x'], ['grant_type' => 'refresh_token'], $app));
        self::assertFalse(CoreRefreshGuard::check($server, ['grant_type' => 'authorization_code', 'client_id' => self::APP], $app));
        self::assertFalse(CoreRefreshGuard::check(['SCRIPT_FILENAME' => self::JSONAPI] + $server, ['grant_type' => 'refresh_token', 'client_id' => self::APP], $app));
        self::assertFalse(CoreRefreshGuard::check($server, ['grant_type' => ['refresh_token'], 'client_id' => self::APP], $app));
        self::assertFalse(CoreRefreshGuard::check($server, ['grant_type' => 'refresh_token', 'client_id' => self::APP], static fn (): ?string => null));
    }

    public function testTheClientIdIsLookedUpOnlyForARefreshOutsideTheJsonApi(): void
    {
        $lookups = 0;
        $count = static function () use (&$lookups): string {
            $lookups++;
            return self::APP;
        };

        CoreRefreshGuard::check(['REQUEST_METHOD' => 'GET', 'SCRIPT_FILENAME' => self::SCRIPT], [], $count);
        CoreRefreshGuard::check(['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT], ['grant_type' => 'authorization_code'], $count);

        self::assertSame(0, $lookups);
    }

    public function testBasicUserSplitsTheHeaderLikeLeague(): void
    {
        self::assertSame('a', CoreRefreshGuard::basicUser('Basic ' . base64_encode('a:')));
        self::assertSame('a', CoreRefreshGuard::basicUser('Basic ' . base64_encode('a:b:c')));
        self::assertSame('', CoreRefreshGuard::basicUser('Basic ' . base64_encode(':b')));
        self::assertNull(CoreRefreshGuard::basicUser('Basic ' . base64_encode('a')));
        self::assertNull(CoreRefreshGuard::basicUser('Basic %%%'));
        self::assertNull(CoreRefreshGuard::basicUser('Bearer ' . base64_encode('a:')));
        self::assertNull(CoreRefreshGuard::basicUser(null));
        self::assertNull(CoreRefreshGuard::basicUser(['Basic x']));
    }

    public function testThePluginAppliesTheGuard(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../AppConnect.php');
        self::assertStringContainsString('CoreRefreshGuard::apply(', $source);
    }
}
