<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Attestation\AttestationPolicy;
use AppConnect\Attestation\AttestationRefused;
use AppConnect\Attestation\DeviceKey;
use AppConnect\Devices\DeviceInput;
use AppConnect\Devices\DeviceRecord;
use AppConnect\Devices\DeviceService;
use AppConnect\Devices\PendingAttestations;
use DateInterval;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * The core's authorization code grant, plus:
 *
 * - PKCE is mandatory: the core asks for a code challenge only from clients
 *   without a secret, and the app client has one there. An exchange without a
 *   verifier is refused, and league refuses a verifier for a code that was
 *   requested without a challenge;
 * - the rule who may use the app: the browser sign-in gives no tokens to an
 *   account that pairing and refresh refuse as well;
 * - the app attestation of the instance ({@see AttestationPolicy}), checked
 *   once code, client and PKCE verifier are; a refusal leaves the code
 *   unused and the challenge used;
 * - with the device fields of a pairing (`device_id`, `device_name`,
 *   `platform`) the device is connected right away, with the attested key.
 *   Without them the key waits for the app's `POST devices`
 *   ({@see PendingAttestations}).
 */
final class GatedAuthCodeGrant extends AuthCodeGrant
{
    private ?AttestationPolicy $attestation = null;
    private ?DeviceService $devices = null;
    /** @var \Closure(string, DeviceRecord): void|null */
    private ?\Closure $onConnected = null;

    /** @var array<mixed> */
    private array $params = [];
    private ?DeviceKey $key = null;
    private bool $attestationRefused = false;
    private ?string $userId = null;
    private ?string $accessTokenId = null;
    private ?string $refreshTokenId = null;
    private ?int $accessTokenExpiry = null;

    /**
     * @param \Closure(string, DeviceRecord): void $onConnected runs for a device connected at the exchange (the mail)
     */
    public function withDevices(AttestationPolicy $attestation, DeviceService $devices, \Closure $onConnected): void
    {
        $this->attestation = $attestation;
        $this->devices = $devices;
        $this->onConnected = $onConnected;
    }

    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL
    ) {
        $this->params = (array) $request->getParsedBody();
        if (!is_string($this->params['code_verifier'] ?? null)) {
            throw OAuthServerException::invalidRequest('code_verifier');
        }
        $db = \DBManager::get();
        $db->beginTransaction();
        try {
            $response = parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
            $row = $this->bindDevice();
            $db->commit();
        } catch (Throwable $exception) {
            if ($this->attestationRefused) {
                // Nothing but the used-up challenge was written so far.
                $db->commit();
            } elseif ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
        if ($row !== null && $this->onConnected !== null && $this->userId !== null) {
            ($this->onConnected)($this->userId, $row);
        }
        return $response;
    }

    /** Runs once the code, the client and the PKCE verifier are checked. */
    protected function issueAccessToken(
        DateInterval $accessTokenTTL,
        ClientEntityInterface $client,
        $userIdentifier,
        array $scopes = []
    ) {
        $this->claimCode();
        $user = \User::find((string) $userIdentifier);
        if (!AccountRefusal::mayHoldTokens($user)) {
            throw AccountRefusal::explain(OAuthServerException::invalidGrant(), $user);
        }
        try {
            $this->key = $this->attestation?->attest(AttestationPolicy::POINT_CODE, $this->params);
        } catch (AttestationRefused $refused) {
            $this->attestationRefused = true;
            throw AttestationError::from($refused);
        }
        $token = parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
        $this->userId = (string) $userIdentifier;
        $this->accessTokenId = (string) $token->getIdentifier();
        $this->accessTokenExpiry = $token->getExpiryDateTime()->getTimestamp();
        return $token;
    }

    /**
     * Locks the code and checks again that it is unused, so of two exchanges
     * at once only one gets tokens; the grant marks it as used at the end.
     */
    private function claimCode(): void
    {
        $code = json_decode($this->decrypt((string) ($this->params['code'] ?? '')), true);
        $revoked = \DBManager::get()->fetchColumn(
            'SELECT `revoked` FROM `oauth2_auth_codes` WHERE `id` = ? FOR UPDATE',
            [(string) ($code['auth_code_id'] ?? '')]
        );
        if ($revoked === false || $revoked === null || (int) $revoked === 1) {
            throw OAuthServerException::invalidGrant();
        }
    }

    protected function issueRefreshToken(AccessTokenEntityInterface $accessToken)
    {
        $token = parent::issueRefreshToken($accessToken);
        $this->refreshTokenId = $token !== null ? (string) $token->getIdentifier() : null;
        return $token;
    }

    /**
     * Connects the device named in the request, or keeps the attested key
     * for its registration. Returns the new device row, if any.
     */
    private function bindDevice(): ?DeviceRecord
    {
        if ($this->devices === null || $this->userId === null || $this->accessTokenId === null) {
            return null;
        }
        $device = DeviceInput::fromValues(
            $this->params['device_id'] ?? null,
            $this->params['device_name'] ?? null,
            $this->params['platform'] ?? null
        );
        if ($device !== null) {
            return $this->devices->connect(
                $this->userId,
                $device,
                DeviceService::VIA_BROWSER,
                $this->accessTokenId,
                $this->refreshTokenId,
                $this->key
            );
        }
        if ($this->key !== null) {
            (new PendingAttestations())->store($this->accessTokenId, $this->key, (int) $this->accessTokenExpiry);
        }
        return null;
    }
}
