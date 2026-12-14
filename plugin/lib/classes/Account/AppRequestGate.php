<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Account;

use AppConnect\Devices\TokenLedger;
use AppConnect\OAuth2\AccessTokenClaims;
use AppConnect\Runtime;

/**
 * Looks at every JSON:API request before the core handles it. When it
 * carries a valid access token of the app client for a person root has
 * blocked for the app ({@see AppBlockList}), the token is revoked and the
 * request refused with 403. So blocking takes effect at once, also for a
 * token the app got through the browser sign-in after the block, and for
 * the core's routes, which the plugin does not answer itself.
 *
 * Requests of other clients and of the browser are not touched. A failure
 * here never breaks the request.
 */
final class AppRequestGate
{
    public const BLOCKED_CODE = 'app-connect-access-blocked';

    private const JSONAPI = '/jsonapi.php/';

    public static function apply(): void
    {
        $path = parse_url(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
        if (!is_string($path) || !str_contains($path, self::JSONAPI)) {
            return;
        }
        try {
            $claims = self::claims();
        } catch (\Throwable $exception) {
            return;
        }
        if ($claims !== null && self::isBlocked($claims)) {
            self::refuseAndExit();
        }
    }

    /** The claims of the request's access token, if it is one of the app client. */
    private static function claims(): ?AccessTokenClaims
    {
        $token = AccessTokenClaims::bearer(self::authorizationHeader());
        if ($token === null || !AccessTokenClaims::looksLikeJwt($token)) {
            return null;
        }
        $settings = Runtime::settings();
        $clientId = $settings->isConnected() ? (string) $settings->clientId() : '';
        $publicKey = $clientId !== '' ? self::publicKey() : null;
        return $publicKey !== null ? AccessTokenClaims::verify($token, $publicKey, $clientId) : null;
    }

    /**
     * The Authorization header. Under mod_php Apache passes it to PHP only
     * through getallheaders(), under FastCGI as HTTP_AUTHORIZATION or, after
     * a rewrite, REDIRECT_HTTP_AUTHORIZATION.
     */
    private static function authorizationHeader(): ?string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (is_string($_SERVER[$key] ?? null) && $_SERVER[$key] !== '') {
                return $_SERVER[$key];
            }
        }
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach (is_array($headers) ? $headers : [] as $name => $value) {
            if (is_string($name) && strcasecmp($name, 'Authorization') === 0 && is_string($value)) {
                return $value;
            }
        }
        return null;
    }

    /** The PEM of the core's public key for access tokens; null when it cannot be read. */
    private static function publicKey(): ?string
    {
        $file = preg_replace('~^file://~', '', (string) (new \Studip\OAuth2\Container())->get('public_key'));
        if (!is_string($file) || !is_readable($file)) {
            return null;
        }
        $key = file_get_contents($file);
        return is_string($key) && $key !== '' ? $key : null;
    }

    private static function isBlocked(AccessTokenClaims $claims): bool
    {
        try {
            if (!AppBlockList::isBlocked($claims->userId)) {
                return false;
            }
            (new TokenLedger())->revokeLineageStep($claims->tokenId);
        } catch (\Throwable $exception) {
            return false;
        }
        return true;
    }

    private static function refuseAndExit(): never
    {
        http_response_code(403);
        header('Content-Type: application/vnd.api+json');
        header('Cache-Control: no-store');
        echo json_encode(['errors' => [[
            'status' => '403',
            'code' => self::BLOCKED_CODE,
            'title' => 'App access is blocked for this account',
        ]]]);
        exit;
    }

    private function __construct()
    {
    }
}
