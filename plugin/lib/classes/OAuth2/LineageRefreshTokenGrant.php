<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Account\AccountGate;
use AppConnect\Attestation\AttestationPolicy;
use AppConnect\Attestation\AttestationRefused;
use AppConnect\Attestation\DeviceKey;
use AppConnect\AfterResponse;
use AppConnect\Account\PrivilegedAccess;
use AppConnect\Devices\ConnectionAge;
use AppConnect\Devices\DeviceRecord;
use AppConnect\Devices\DeviceService;
use AppConnect\Devices\LineageEnded;
use AppConnect\Devices\ReplacedTokens;
use AppConnect\Devices\TokenLineage;
use AppConnect\Mail\ConnectionEndedMail;
use AppConnect\Mail\UnregisteredSignInMail;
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
 * When the answer to a refresh got lost, the app comes with the used-up
 * refresh token again. As long as nobody has used the pair it missed, that
 * pair is replaced as if it had been presented. Once it was used, a used-up
 * token that comes back ({@see ReplacedTokens}) ends the connection, and
 * the person gets a mail ({@see ConnectionEndedMail}). A connection older
 * than the operator's maximum age ({@see ConnectionAge}) cannot be
 * refreshed either; its device counts as removed.
 *
 * A sign-in without a registered device cannot be refreshed: the browser
 * sign-in registers its device with the first access token, so one that did
 * not is ended within that token's hour, and the person gets a mail
 * ({@see UnregisteredSignInMail}).
 *
 * With app attestation on ({@see AttestationPolicy}), the refresh carries a
 * signature with the key bound to the device; the App Attest counter is
 * stored, and under observe a device without a key may add one.
 *
 * Someone kept out of the app learns the reason with the refusal
 * ({@see AccountRefusal}), also when the token itself is already revoked:
 * blocking a person ends their tokens at once.
 */
final class LineageRefreshTokenGrant extends RefreshTokenGrant
{
    /** The device row locked for this refresh, null when the token belongs to no device. */
    private ?int $boundRowId = null;
    /** The bound refresh token this refresh replaces. */
    private string $replacedTokenId = '';
    /** Whether the app came with a used-up token after a lost answer. */
    private bool $retried = false;
    /** @var array<string, string|null> tokens opened in this request, null for one that cannot be opened */
    private array $opened = [];
    private ?string $newAccessTokenId = null;
    private ?string $newRefreshTokenId = null;
    private ?string $revokedInCore = null;
    /** @var array{0: string, 1: string}|null access and refresh token id of an account that may no longer use the app */
    private ?array $accountEnded = null;
    /** @var array{0: string, 1: string}|null access and refresh token id of a connection past its maximum age */
    private ?array $tooOld = null;
    /** @var array{0: string, 1: int, 2: string}|null user, device row and device name of a connection whose used-up token came back */
    private ?array $reused = null;
    /** @var array{0: string, 1: string, 2: string}|null access and refresh token id and user of a sign-in without a device */
    private ?array $unregistered = null;

    public function __construct(
        RefreshTokenRepositoryInterface $refreshTokenRepository,
        private readonly TokenLineage $lineage,
        private readonly DeviceService $devices,
        private readonly ?AttestationPolicy $attestation = null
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
                $this->lineage->rebind(
                    $this->boundRowId,
                    $this->replacedTokenId,
                    !$this->retried,
                    $this->newAccessTokenId,
                    $this->newRefreshTokenId
                );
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
            if ($this->tooOld !== null) {
                $this->devices->revokePair($this->tooOld[0], $this->tooOld[1]);
            }
            if ($this->reused !== null) {
                [$userId, $rowId, $name] = $this->reused;
                $now = time();
                if ($this->devices->remove($userId, $rowId)) {
                    AfterResponse::run(static fn () => ConnectionEndedMail::send($userId, $name, $now));
                }
            }
            if ($this->unregistered !== null) {
                [$accessTokenId, $refreshTokenId, $userId] = $this->unregistered;
                $this->devices->revokePair($accessTokenId, $refreshTokenId);
                $now = time();
                AfterResponse::run(static fn () => UnregisteredSignInMail::send($userId, $now));
            }
            throw $exception;
        }
    }

    protected function validateOldRefreshToken(ServerRequestInterface $request, $clientId)
    {
        try {
            $data = parent::validateOldRefreshToken($request, $clientId);
        } catch (OAuthServerException $refused) {
            $data = $this->afterLostAnswer($request, (string) $clientId);
            if ($data === null) {
                $this->endOnReuse($request, (string) $clientId);
                throw AccountRefusal::explain($refused, $this->ownerOf($request, (string) $clientId));
            }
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
            // device refresh again.
            throw AccountRefusal::explain(
                OAuthServerException::invalidRefreshToken('Privileged accounts are not allowed in the app'),
                $user
            );
        }
        // Locks the device row and the refresh token row, then checks the
        // refresh token again: a removal or a parallel refresh that came
        // first has revoked it by now.
        $this->replacedTokenId = (string) $data['refresh_token_id'];
        $this->boundRowId = $this->lineage->lock($this->replacedTokenId);
        if ($this->boundRowId === null) {
            // A browser sign-in registers its device with the first access
            // token (POST devices). One that never did ends here, and the
            // person learns of it.
            $this->unregistered = [(string) $data['access_token_id'], (string) $data['refresh_token_id'], (string) $data['user_id']];
            throw OAuthServerException::invalidRefreshToken('The sign-in has no registered device');
        }
        $device = DeviceRecord::find($this->boundRowId);
        if ($device !== null && ConnectionAge::isOver((int) $device->paired_at, ConnectionAge::configuredDays(), time())) {
            $this->tooOld = [(string) $data['access_token_id'], (string) $data['refresh_token_id']];
            throw OAuthServerException::invalidRefreshToken('The connection reached its maximum age');
        }
        if ($device !== null && $this->attestation !== null) {
            $this->checkDeviceProof($request, (string) $clientId, $device);
        }
        return $data;
    }

    /**
     * The payload to go on with when a refused refresh token was used up and
     * the pair issued for it never used: the token's own, naming that pair.
     *
     * @return array<string, mixed>|null
     */
    private function afterLostAnswer(ServerRequestInterface $request, string $clientId): ?array
    {
        $data = $this->genuinePayload($request, $clientId);
        if ($data === null || !is_string($data['refresh_token_id'] ?? null) || (int) ($data['expire_time'] ?? 0) < time()) {
            return null;
        }
        $pair = $this->lineage->unclaimedPair($data['refresh_token_id']);
        if ($pair === null) {
            return null;
        }
        $this->retried = true;
        return array_merge($data, $pair);
    }

    /** Opens each token once per request: every time costs a key derivation. */
    protected function decrypt($encryptedData)
    {
        $token = (string) $encryptedData;
        if (!array_key_exists($token, $this->opened)) {
            $this->opened[$token] = null;
            $this->opened[$token] = parent::decrypt($token);
        }
        return $this->opened[$token] ?? throw new \LogicException('The token cannot be opened');
    }

    /**
     * Checks the signature of the refresh with the device's key and stores
     * what it changes: the App Attest counter, or a key added under observe.
     */
    private function checkDeviceProof(ServerRequestInterface $request, string $clientId, DeviceRecord $device): void
    {
        $refreshToken = $this->getRequestParameter('refresh_token', $request);
        try {
            $check = $this->attestation?->refresh(
                (array) $request->getParsedBody(),
                $clientId,
                is_string($refreshToken) ? $refreshToken : '',
                DeviceKey::fromColumns($device->toArray())
            );
        } catch (AttestationRefused $refused) {
            throw AttestationError::from($refused);
        }
        if ($check?->newKey !== null) {
            $device->setData($check->newKey->columns());
            $device->store();
        } elseif ($check?->counter !== null) {
            $device->attest_counter = $check->counter;
            $device->store();
        }
    }

    /** The account a genuine refresh token of $clientId belongs to, valid or not; null for anything else. */
    private function ownerOf(ServerRequestInterface $request, string $clientId): ?\User
    {
        $data = $this->genuinePayload($request, $clientId);
        return $data !== null ? \User::find((string) $data['user_id']) : null;
    }

    /**
     * Notes a refused refresh token that the device had used up already:
     * past the grace, its connection ends once the transaction
     * is rolled back, and the person learns of it.
     */
    private function endOnReuse(ServerRequestInterface $request, string $clientId): void
    {
        try {
            $data = $this->genuinePayload($request, $clientId);
            $replaced = is_string($data['refresh_token_id'] ?? null) ? (new ReplacedTokens())->find($data['refresh_token_id']) : null;
            if ($replaced === null || !$replaced['successor_used'] || !ReplacedTokens::isReuse($replaced['replaced_at'], time())) {
                return;
            }
            $device = DeviceRecord::findOneBySQL('`id` = ? AND `revoked_at` IS NULL', [$replaced['device_row_id']]);
            if ($device !== null) {
                $this->reused = [(string) $device->user_id, (int) $device->id, (string) $device->name];
            }
        } catch (Throwable $exception) {
            error_log('app-connect: reused refresh token not traced (' . get_class($exception) . ')');
        }
    }

    /** @return array<string, mixed>|null the payload of a genuine refresh token of $clientId, valid or not */
    private function genuinePayload(ServerRequestInterface $request, string $clientId): ?array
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
        return $data;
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
