<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

/**
 * The claims of an access token of the app client. Access tokens are JWTs
 * signed by the core with RS256; the signature is checked against the core's
 * public key and the audience must be the app client. The expiry is not
 * checked: callers decide what an expired token means for them.
 */
final class AccessTokenClaims
{
    /** Longer values are no token of the core. */
    public const MAX_LENGTH = 8192;

    /**
     * The signature may be written in every way the core accepts: without the
     * PHP extension sodium its JWT library also takes the standard Base64
     * alphabet, padding and white space there. A stricter pattern would let
     * such a token of the app pass as one of nobody.
     */
    private const JWT = '~^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_+/=\s-]+$~';

    /**
     * @param string $tokenId `jti`, the id in `oauth2_access_tokens`
     * @param string $userId `sub`, the person the token acts for
     */
    public function __construct(
        public readonly string $tokenId,
        public readonly string $userId,
    ) {
    }

    public static function looksLikeJwt(string $token): bool
    {
        return strlen($token) <= self::MAX_LENGTH && preg_match(self::JWT, $token) === 1;
    }

    /** The claims of a valid access token of $clientId, null for anything else. */
    public static function verify(string $jwt, string $publicKey, string $clientId): ?self
    {
        $jwt = trim($jwt);
        if ($clientId === '' || !self::looksLikeJwt($jwt)) {
            return null;
        }
        [$header, $payload, $signature] = explode('.', $jwt);
        $headerData = self::decodeJson(self::base64UrlDecode($header));
        if (($headerData['alg'] ?? null) !== 'RS256') {
            return null;
        }
        $rawSignature = self::base64UrlDecode($signature);
        $key = openssl_pkey_get_public($publicKey);
        if ($rawSignature === null || $key === false
            || openssl_verify($header . '.' . $payload, $rawSignature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        $claims = self::decodeJson(self::base64UrlDecode($payload));
        $id = $claims['jti'] ?? null;
        $subject = $claims['sub'] ?? null;
        if (!is_string($id) || $id === '' || !self::isAudience($claims['aud'] ?? null, $clientId)) {
            return null;
        }
        return new self($id, is_scalar($subject) ? (string) $subject : '');
    }

    /** The bearer token of an `Authorization` header, null without one. */
    public static function bearer(mixed $header): ?string
    {
        if (!is_string($header) || preg_match('/^\s*Bearer\s+(\S.*)$/is', $header, $match) !== 1) {
            return null;
        }
        return trim($match[1]);
    }

    /** The core writes a single audience as a string, some versions as a list of one. */
    private static function isAudience(mixed $audience, string $clientId): bool
    {
        if (is_array($audience)) {
            return count($audience) === 1 && ClientId::names(reset($audience), $clientId);
        }
        return ClientId::names($audience, $clientId);
    }

    private static function base64UrlDecode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }

    /** @return array<string, mixed>|null */
    private static function decodeJson(?string $json): ?array
    {
        if ($json === null) {
            return null;
        }
        try {
            $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return null;
        }
        return is_array($data) && !array_is_list($data) ? $data : null;
    }
}
