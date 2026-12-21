<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Account\AccountGate;
use AppConnect\Account\PrivilegedAccess;
use AppConnect\Devices\DeviceService;
use AppConnect\Devices\LineageEnded;
use AppConnect\Devices\TokenLineage;
use DateInterval;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * The core refresh grant, plus: the device bound to the old refresh token is
 * moved to the new pair in the same transaction, so the binding always points
 * at the current tokens of the lineage.
 *
 * The core page "Drittanwendungen" revokes only the access token. A refresh
 * token whose access token was revoked there is therefore refused here, the
 * refresh token is revoked and the device counts as removed.
 *
 * The same happens when the account may no longer use the app (locked,
 * expired, not activated, see {@see AccountGate}): the pair is revoked and
 * the device counts as removed.
 *
 * Someone kept out of the app learns the reason with the refusal
 * ({@see AccountRefusal}), also when the token itself is already revoked:
 * blocking a person ends their tokens at once.
 */
final class LineageRefreshTokenGrant extends RefreshTokenGrant
{
    /** The device row locked for this refresh, null when the token belongs to no device. */
    private ?int $boundRowId = null;
    private ?string $newAccessTokenId = null;
    private ?string $newRefreshTokenId = null;
    private ?string $revokedInCore = null;
    /** @var array{0: string, 1: string}|null access and refresh token id of an account that may no longer use the app */
    private ?array $accountEnded = null;

    public function __construct(
        RefreshTokenRepositoryInterface $refreshTokenRepository,
        private readonly TokenLineage $lineage,
        private readonly DeviceService $devices
    )
    {
        parent::__construct($refreshTokenRepository);
    }

    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL
    ) {
        $db = \DBManager::get();
        $db->beginTransaction();
        try {
            $response = parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
            if ($this->boundRowId !== null && $this->newAccessTokenId !== null) {
                $this->lineage->rebind($this->boundRowId, $this->newAccessTokenId, $this->newRefreshTokenId);
            }
            $db->commit();
            return $response;
        } catch (LineageEnded) {
            $db->rollBack();
            throw OAuthServerException::invalidRefreshToken('Token has been revoked');
        } catch (Throwable $exception) {
            $db->rollBack();
            if ($this->revokedInCore !== null) {
                $this->lineage->endRevoked($this->revokedInCore);
            }
            if ($this->accountEnded !== null) {
                $this->devices->revokePair($this->accountEnded[0], $this->accountEnded[1]);
            }
            throw $exception;
        }
    }

    protected function validateOldRefreshToken(ServerRequestInterface $request, $clientId)
    {
        try {
            $data = parent::validateOldRefreshToken($request, $clientId);
        } catch (OAuthServerException $refused) {
            throw AccountRefusal::explain($refused, $this->ownerOf($request, (string) $clientId));
        }
        // A normal refresh revokes both tokens, so a revoked access token with
        // a valid refresh token means a revocation in the core.
        if ($this->lineage->isAccessTokenRevoked((string) $data['access_token_id'])) {
            $this->revokedInCore = (string) $data['refresh_token_id'];
            throw OAuthServerException::invalidRefreshToken('Token has been revoked');
        }
        $user = \User::find((string) $data['user_id']);
        if (!AccountGate::mayUseApp($user)) {
            $this->accountEnded = [(string) $data['access_token_id'], (string) $data['refresh_token_id']];
            throw AccountRefusal::explain(OAuthServerException::invalidRefreshToken('The account cannot use the app'), $user);
        }
        if (!PrivilegedAccess::allows($user)) {
            // The operator keeps admin and root out of the app
            // (APP_CONNECT_WEB_LOGIN_PRIVILEGED off). Reversible on purpose: the
            // tokens are not revoked, so turning the switch back on lets the
            // device refresh again (#60).
            throw AccountRefusal::explain(
                OAuthServerException::invalidRefreshToken('Privileged accounts are not allowed in the app'),
                $user
            );
        }
        // Locks the device row and the refresh token row, then checks the
        // refresh token again: a removal or a parallel refresh that came
        // first has revoked it by now.
        $this->boundRowId = $this->lineage->lock((string) $data['refresh_token_id']);
        return $data;
    }

    /** The account a genuine refresh token of $clientId belongs to, valid or not; null for anything else. */
    private function ownerOf(ServerRequestInterface $request, string $clientId): ?\User
    {
        $token = $this->getRequestParameter('refresh_token', $request);
        if (!is_string($token)) {
            return null;
        }
        try {
            $data = json_decode($this->decrypt($token), true);
        } catch (\LogicException) {
            return null;
        }
        if (!is_array($data) || !is_string($data['user_id'] ?? null) || ($data['client_id'] ?? null) !== $clientId) {
            return null;
        }
        return \User::find($data['user_id']);
    }

    protected function issueAccessToken(
        DateInterval $accessTokenTTL,
        ClientEntityInterface $client,
        $userIdentifier,
        array $scopes = []
    ) {
        $token = parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
        $this->newAccessTokenId = (string) $token->getIdentifier();
        return $token;
    }

    protected function issueRefreshToken(AccessTokenEntityInterface $accessToken)
    {
        $token = parent::issueRefreshToken($accessToken);
        $this->newRefreshTokenId = $token !== null ? (string) $token->getIdentifier() : null;
        return $token;
    }
}
