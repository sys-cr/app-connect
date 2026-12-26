<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use Studip\OAuth2\Bridge\ClientEntity;
use Studip\OAuth2\Bridge\ClientRepository;

/**
 * The app client as the plugin's own token endpoint sees it: a public client,
 * as every app installation is one.
 *
 * In the core the client carries a secret nobody knows
 * ({@see ClientProvisioner::unknownSecret()}), so the core's token endpoint
 * refuses it by itself, also in a request that runs without the plugin. Here
 * the app proves itself with PKCE, its refresh token or a pairing code
 * instead. Any other client stays as the core has it.
 */
final class AppClientRepository extends ClientRepository
{
    private const GRANTS = ['authorization_code', 'refresh_token'];

    public function __construct(private readonly string $appClientId)
    {
    }

    public function getClientEntity($clientIdentifier): ?ClientEntityInterface
    {
        $client = parent::getClientEntity($clientIdentifier);
        if ($client === null || !$this->isApp($clientIdentifier)) {
            return $client;
        }
        return new ClientEntity($client->getIdentifier(), $client->getName(), $client->getRedirectUri(), false);
    }

    public function validateClient($clientIdentifier, $clientSecret, $grantType): bool
    {
        if (!$this->isApp($clientIdentifier)) {
            return parent::validateClient($clientIdentifier, $clientSecret, $grantType);
        }
        return in_array($grantType, self::GRANTS, true) && parent::getClientEntity($clientIdentifier) !== null;
    }

    private function isApp(mixed $clientIdentifier): bool
    {
        return $this->appClientId !== '' && $clientIdentifier === $this->appClientId;
    }
}
