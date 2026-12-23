<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Routes;

use AppConnect\Attestation\ChallengeStore;
use AppConnect\Attestation\DatabaseChallengeStore;
use AppConnect\RateLimit\DatabaseCounterStore;
use AppConnect\RateLimit\Limits;
use AppConnect\RateLimit\RateLimiter;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * POST /jsonapi.php/v1/app-connect/attestation/challenge – a one-time
 * challenge for an app attestation (contract/attestation.md), named
 * `attestation.challengeEndpoint` in the discovery. Without sign-in; every
 * request counts towards the rate limit.
 */
final class AttestationChallengeCreate extends Route
{
    public function __invoke(Request $request, Response $response, $args): Response
    {
        $settings = $this->settings;
        if (!$settings->isConnected()) {
            return JsonErrors::write($response, 404, 'app-connect-disabled', 'App connection is switched off');
        }
        if ($settings->attestationMode() === 'off') {
            return JsonErrors::write($response, 404, 'app-connect-attestation-off', 'App attestation is switched off');
        }
        $limits = Limits::attestationChallenges();
        $limiter = new RateLimiter(new DatabaseCounterStore(), $limits, $settings->rateLimitKey());
        $address = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        if ($limiter->isBlocked($address)) {
            return JsonErrors::write($response, 429, 'app-connect-too-many-requests', 'Too many challenges, try again later')
                ->withHeader('Retry-After', (string) $limits->perAddressWindow);
        }
        $limiter->record($address);

        $challenge = (new DatabaseChallengeStore())->issue(time());
        return JsonResponse::write($response, ['challenge' => $challenge, 'expiresIn' => ChallengeStore::TTL], 201)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Pragma', 'no-cache');
    }
}
