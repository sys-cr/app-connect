<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\OAuth2\CoreTokenGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The app client gets tokens only at the plugin's endpoint. */
final class CoreTokenGuardTest extends TestCase
{
    private const APP = '7';
    private const SCRIPT = '/var/www/studip/public/dispatch.php';
    private const JSONAPI = '/var/www/studip/public/jsonapi.php';

    public function testEveryTokenRequestOfTheAppClientAtTheCoreEndpointIsRefused(): void
    {
        self::assertTrue(CoreTokenGuard::refuses('POST', false, 'refresh_token', [self::APP, null], self::APP));
        self::assertTrue(CoreTokenGuard::refuses('post', false, 'refresh_token', [null, self::APP], self::APP));
        self::assertTrue(CoreTokenGuard::refuses('POST', false, 'authorization_code', [self::APP, null], self::APP));
        self::assertTrue(CoreTokenGuard::refuses('POST', false, 'client_credentials', [null, self::APP], self::APP));
    }

    public function testEverythingElsePasses(): void
    {
        // Other clients, forms without a grant, the plugin's endpoint, other methods.
        self::assertFalse(CoreTokenGuard::refuses('POST', false, 'refresh_token', ['8', null], self::APP));
        self::assertFalse(CoreTokenGuard::refuses('POST', false, null, [self::APP, null], self::APP));
        self::assertFalse(CoreTokenGuard::refuses('POST', true, 'refresh_token', [self::APP, null], self::APP));
        self::assertFalse(CoreTokenGuard::refuses('GET', false, 'refresh_token', [self::APP, null], self::APP));
        // No app client yet.
        self::assertFalse(CoreTokenGuard::refuses('POST', false, 'refresh_token', [self::APP, null], null));
    }

    /** @return iterable<string, array{array<string, string>, array<string, mixed>}> */
    public static function tokenRequestsOfTheAppClient(): iterable
    {
        $server = ['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT];
        $basic = 'Basic ' . base64_encode(self::APP . ':');
        yield 'client_id in the body' => [$server, ['grant_type' => 'refresh_token', 'client_id' => self::APP]];
        yield 'PHP_AUTH_USER (mod_php)' => [$server + ['PHP_AUTH_USER' => self::APP], ['grant_type' => 'refresh_token']];
        yield 'HTTP_AUTHORIZATION (FastCGI)' => [$server + ['HTTP_AUTHORIZATION' => $basic], ['grant_type' => 'refresh_token']];
        yield 'REDIRECT_HTTP_AUTHORIZATION (rewrite)' => [$server + ['REDIRECT_HTTP_AUTHORIZATION' => $basic], ['grant_type' => 'refresh_token']];
        yield 'with a secret' => [$server + ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode(self::APP . ':s:e')], ['grant_type' => 'refresh_token']];
        yield 'lower-case scheme' => [$server + ['HTTP_AUTHORIZATION' => 'basic ' . base64_encode(self::APP . ':')], ['grant_type' => 'refresh_token']];
        yield 'another client in the body' => [$server + ['HTTP_AUTHORIZATION' => $basic], ['grant_type' => 'refresh_token', 'client_id' => '8']];
        foreach (['07', '7.0', ' 7', '+7', '7 ', '70e-1', ['7']] as $spelling) {
            yield 'spelled ' . json_encode($spelling) => [$server, ['grant_type' => 'refresh_token', 'client_id' => $spelling]];
        }
        yield 'spelled 07 in basic auth' => [
            $server + ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('07:')], ['grant_type' => 'refresh_token'],
        ];
        yield 'characters outside Base64' => [$server + ['HTTP_AUTHORIZATION' => 'Basic N! zo='], ['grant_type' => 'refresh_token']];
        yield 'code exchange' => [$server, ['grant_type' => 'authorization_code', 'client_id' => self::APP, 'code' => 'c']];
        yield 'code exchange in basic auth' => [$server + ['HTTP_AUTHORIZATION' => $basic], ['grant_type' => 'authorization_code']];
    }

    /**
     * @param array<string, string> $server
     * @param array<string, mixed> $post
     */
    #[DataProvider('tokenRequestsOfTheAppClient')]
    public function testTheCheckFindsTheAppClientWhereverLeagueFindsIt(array $server, array $post): void
    {
        self::assertTrue(CoreTokenGuard::check($server, $post, static fn (): string => self::APP));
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
            self::assertTrue(CoreTokenGuard::check($server, $post, static fn (): string => self::APP), $uri);
        }
    }

    public function testTheCheckLetsOtherRequestsThrough(): void
    {
        $server = ['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT];
        $app = static fn (): string => self::APP;
        $other = 'Basic ' . base64_encode('8:');

        self::assertFalse(CoreTokenGuard::check($server + ['HTTP_AUTHORIZATION' => $other], ['grant_type' => 'refresh_token'], $app));
        self::assertFalse(CoreTokenGuard::check($server + ['HTTP_AUTHORIZATION' => 'Bearer x'], ['grant_type' => 'refresh_token'], $app));
        self::assertFalse(CoreTokenGuard::check($server, ['client_id' => self::APP, 'state' => 'x'], $app));
        self::assertFalse(CoreTokenGuard::check(['SCRIPT_FILENAME' => self::JSONAPI] + $server, ['grant_type' => 'refresh_token', 'client_id' => self::APP], $app));
        self::assertFalse(CoreTokenGuard::check($server, ['grant_type' => ['refresh_token'], 'client_id' => self::APP], $app));
        self::assertFalse(CoreTokenGuard::check($server, ['grant_type' => 'refresh_token', 'client_id' => self::APP], static fn (): ?string => null));
    }

    /** A name and password in front of the whole site is no client. */
    public function testABasicAuthUserOfTheSiteIsNoClient(): void
    {
        $server = ['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT, 'PHP_AUTH_USER' => 'campus'];

        self::assertFalse(CoreTokenGuard::check($server, ['grant_type' => 'refresh_token', 'client_id' => '8'], static fn (): string => self::APP));
    }

    public function testTheClientIdIsLookedUpOnlyForATokenRequestOutsideTheJsonApi(): void
    {
        $lookups = 0;
        $count = static function () use (&$lookups): string {
            $lookups++;
            return self::APP;
        };

        CoreTokenGuard::check(['REQUEST_METHOD' => 'GET', 'SCRIPT_FILENAME' => self::SCRIPT], [], $count);
        CoreTokenGuard::check(['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::SCRIPT], ['state' => 'x'], $count);
        CoreTokenGuard::check(['REQUEST_METHOD' => 'POST', 'SCRIPT_FILENAME' => self::JSONAPI], ['grant_type' => 'authorization_code'], $count);

        self::assertSame(0, $lookups);
    }

    public function testBasicUserSplitsTheHeaderLikeLeague(): void
    {
        self::assertSame('a', CoreTokenGuard::basicUser('Basic ' . base64_encode('a:')));
        self::assertSame('a', CoreTokenGuard::basicUser('Basic ' . base64_encode('a:b:c')));
        self::assertSame('', CoreTokenGuard::basicUser('Basic ' . base64_encode(':b')));
        self::assertNull(CoreTokenGuard::basicUser('Basic ' . base64_encode('a')));
        self::assertNull(CoreTokenGuard::basicUser('Basic %%%'));
        self::assertNull(CoreTokenGuard::basicUser('Bearer ' . base64_encode('a:')));
        self::assertNull(CoreTokenGuard::basicUser(null));
        self::assertNull(CoreTokenGuard::basicUser(['Basic x']));
    }

    public function testThePluginAppliesTheGuard(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../AppConnect.php');
        self::assertStringContainsString('CoreTokenGuard::apply(', $source);
    }
}
