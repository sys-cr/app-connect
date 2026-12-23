<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Routes;

use AppConnect\Devices\DeviceRecord;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Accepts only an OAuth2 token of the app client for the signed-in person.
 * The JSON:API also lets sessions, HTTP Basic and tokens of other OAuth2
 * clients through; every plugin route that needs a sign-in uses this check,
 * since the plugin serves the Stud.App only and a third-party token must
 * never turn into access that outlives it.
 */
final class AppToken
{
    /**
     * Null when the request carries the app's token for $userId, else the
     * error response. With $withDevice the token must also belong to a
     * registered device ({@see self::deviceRequired()}).
     */
    public static function refusal(
        Request $request,
        Response $response,
        string $clientId,
        string $userId,
        bool $withDevice = false
    ): ?Response {
        $validated = self::validated($request, $response, $clientId);
        if ($validated instanceof Response) {
            return $validated;
        }
        if ((string) $validated->getAttribute('oauth_user_id') !== $userId) {
            return self::tokenRequired($response);
        }
        if ($withDevice && !self::hasDevice((string) $validated->getAttribute('oauth_access_token_id'), $userId)) {
            return self::deviceRequired($response);
        }
        return null;
    }

    /** Whether $accessTokenId is bound to an active device of $userId. */
    public static function hasDevice(string $accessTokenId, string $userId): bool
    {
        return DeviceRecord::countBySQL(
            '`access_token_id` = ? AND `user_id` = ? AND `revoked_at` IS NULL',
            [$accessTokenId, $userId]
        ) > 0;
    }

    /**
     * A sign-in without a registered device gets nothing that outlasts its
     * token: no web session and no calendar key. The app registers right
     * after the browser sign-in, so it never meets this answer.
     */
    public static function deviceRequired(Response $response): Response
    {
        return JsonErrors::write($response, 403, 'app-connect-device-required', 'The sign-in has no registered device');
    }

    /**
     * The request with the attributes of a valid token of the app client
     * (`oauth_user_id`, `oauth_access_token_id`), else the error response.
     */
    public static function validated(Request $request, Response $response, string $clientId): Request|Response
    {
        try {
            $validated = (new \Studip\OAuth2\Container())->get(ResourceServer::class)->validateAuthenticatedRequest($request);
        } catch (OAuthServerException $exception) {
            return self::tokenRequired($response);
        }
        if ((string) $validated->getAttribute('oauth_client_id') !== $clientId) {
            return JsonErrors::write($response, 403, 'app-connect-wrong-client', 'The token does not belong to the app');
        }
        return $validated;
    }

    public static function tokenRequired(Response $response): Response
    {
        return JsonErrors::write($response, 401, 'app-connect-token-required', 'An OAuth2 token of the app is required');
    }
}
