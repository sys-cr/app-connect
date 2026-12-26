<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Routes;

use AppConnect\OAuth2\AccountRefusal;
use AppConnect\OAuth2\PairingGrant;
use AppConnect\OAuth2\TokenServer;
use AppConnect\RateLimit\DatabaseCounterStore;
use AppConnect\RateLimit\Limits;
use AppConnect\RateLimit\RateLimiter;
use AppConnect\Usage\Classification;
use AppConnect\Usage\ErrorContext;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * POST /jsonapi.php/v1/app-connect/token – the token endpoint the discovery
 * names (RFC 6749 § 3.2). It accepts the app client only: authorization_code
 * (browser sign-in), refresh_token (keeps the device binding on the current
 * pair) and the pairing grant. Too many refused requests from one address
 * are answered with 429 without opening their tokens; the pairing grant counts
 * its own failures. An OAuth2 error is counted with its type or,
 * for an account kept out of the app, with that reason.
 */
final class TokenCreate extends Route
{
    public function __invoke(Request $request, Response $response, $args): Response
    {
        $settings = $this->settings;
        if (!$settings->isConnected()) {
            return JsonErrors::write($response, 404, 'app-connect-disabled', 'App connection is switched off');
        }
        $response = $response->withHeader('Cache-Control', 'no-store')->withHeader('Pragma', 'no-cache');

        $params = (array) $request->getParsedBody();
        if (($params['client_id'] ?? null) !== $settings->clientId()) {
            return self::refuse(OAuthServerException::invalidClient($request), $response);
        }

        $address = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        $limiter = ($params['grant_type'] ?? null) === PairingGrant::IDENTIFIER
            ? null
            : new RateLimiter(new DatabaseCounterStore(), Limits::refusedTokenRequests(), $settings->rateLimitKey());
        if ($limiter?->isBlocked($address)) {
            return self::refuse(
                new OAuthServerException('Too many refused requests, try again later.', 12, 'slow_down', 429),
                $response->withHeader('Retry-After', '600')
            );
        }
        try {
            return TokenServer::create($settings, $address)->respondToAccessTokenRequest($request, $response);
        } catch (OAuthServerException $exception) {
            $limiter?->record($address);
            return self::refuse($exception, $response);
        }
    }

    private static function refuse(OAuthServerException $error, Response $response): Response
    {
        $reason = $error->getPayload()[AccountRefusal::MEMBER]
            ?? Classification::OAUTH_PREFIX . str_replace('_', '-', $error->getErrorType());
        ErrorContext::note($error->getHttpStatusCode(), (string) $reason, '');
        return $error->generateHttpResponse($response);
    }
}
