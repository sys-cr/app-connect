<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\OAuth2\AccessTokenClaims;
use PHPUnit\Framework\TestCase;

/** The access tokens of the app client the request gate recognises. */
final class AccessTokenClaimsTest extends TestCase
{
    private const CLIENT = '7';

    private static \OpenSSLAsymmetricKey $key;
    private static string $publicKey;

    public static function setUpBeforeClass(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        self::$key = $key;
        self::$publicKey = (string) openssl_pkey_get_details($key)['key'];
    }

    public function testASignedTokenOfTheAppNamesItsIdAndPerson(): void
    {
        $claims = AccessTokenClaims::verify(self::jwt(['jti' => 'tok1', 'sub' => 'user1', 'aud' => self::CLIENT]), self::$publicKey, self::CLIENT);
        self::assertNotNull($claims);
        self::assertSame('tok1', $claims->tokenId);
        self::assertSame('user1', $claims->userId);
    }

    /** The core writes the client id into the token as the request spelled it. */
    public function testATokenCountsAsTheAppsInEverySpellingOfItsClientId(): void
    {
        foreach (['07', '7.0', ' 7', '+7', 7, ['07']] as $audience) {
            $jwt = self::jwt(['jti' => 'tok1', 'sub' => 'user1', 'aud' => $audience]);
            self::assertNotNull(AccessTokenClaims::verify($jwt, self::$publicKey, self::CLIENT), (string) json_encode($audience));
        }
    }

    public function testTokensOfOtherClientsForgedOrBrokenOnesAreRefused(): void
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($other);
        foreach ([
            self::jwt(['jti' => 'tok1', 'sub' => 'user1', 'aud' => '8']),
            self::jwt(['jti' => 'tok1', 'sub' => 'user1', 'aud' => self::CLIENT], $other),
            self::jwt(['sub' => 'user1', 'aud' => self::CLIENT]),
            'not.a.token',
            '',
        ] as $token) {
            self::assertNull(AccessTokenClaims::verify($token, self::$publicKey, self::CLIENT));
        }
        self::assertNull(AccessTokenClaims::verify(self::jwt(['jti' => 'tok1', 'aud' => '']), self::$publicKey, ''));
    }

    /** Without the PHP extension sodium the core's JWT library accepts these spellings. */
    public function testATokenCountsAsTheAppsInEverySpellingOfItsSignature(): void
    {
        $jwt = self::jwt(['jti' => 'tok1', 'sub' => 'user1', 'aud' => self::CLIENT]);
        [$header, $payload, $signature] = explode('.', $jwt);
        $standard = strtr($signature, '-_', '+/');
        foreach ([$standard, $standard . '==', substr($signature, 0, 20) . ' ' . substr($signature, 20)] as $spelling) {
            $token = AccessTokenClaims::bearer("Bearer $header.$payload.$spelling");
            self::assertNotNull($token);
            self::assertTrue(AccessTokenClaims::looksLikeJwt($token), $spelling);
            self::assertNotNull(AccessTokenClaims::verify($token, self::$publicKey, self::CLIENT), $spelling);
        }
    }

    public function testTheBearerTokenIsTakenFromTheHeader(): void
    {
        self::assertSame('abc.def.ghi', AccessTokenClaims::bearer('Bearer abc.def.ghi'));
        self::assertSame('abc', AccessTokenClaims::bearer(' bearer  abc '));
        self::assertNull(AccessTokenClaims::bearer('Basic dXNlcjpwYXNz'));
        self::assertNull(AccessTokenClaims::bearer(null));
        self::assertSame('a b', AccessTokenClaims::bearer('Bearer a b'));
        self::assertNull(AccessTokenClaims::bearer('Bearer '));
    }

    /** @param array<string, mixed> $claims */
    private static function jwt(array $claims, ?\OpenSSLAsymmetricKey $key = null): string
    {
        $input = self::base64Url((string) json_encode(['typ' => 'JWT', 'alg' => 'RS256']))
            . '.' . self::base64Url((string) json_encode($claims));
        openssl_sign($input, $signature, $key ?? self::$key, OPENSSL_ALGO_SHA256);
        return $input . '.' . self::base64Url($signature);
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
