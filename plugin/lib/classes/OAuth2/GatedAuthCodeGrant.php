<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use DateInterval;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant;

/**
 * The core's authorization code grant, plus the rule who may use the app: the
 * browser sign-in gives no tokens to an account that pairing and refresh
 * refuse as well.
 */
final class GatedAuthCodeGrant extends AuthCodeGrant
{
    /** Runs once the code, the client and the PKCE verifier are checked. */
    protected function issueAccessToken(
        DateInterval $accessTokenTTL,
        ClientEntityInterface $client,
        $userIdentifier,
        array $scopes = []
    ) {
        $user = \User::find((string) $userIdentifier);
        if (!AccountRefusal::mayHoldTokens($user)) {
            throw AccountRefusal::explain(OAuthServerException::invalidGrant(), $user);
        }
        return parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
    }
}
