<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Audit\EventLog;
use AppConnect\Discovery\DiscoveryBuilder;
use AppConnect\Settings\Settings;
use Studip\OAuth2\Models\Client;

/**
 * Manages the one OAuth2 client all app installations of the instance share.
 * For the core it is a confidential client whose secret nobody knows; the
 * plugin's token endpoint treats it as the public client it is
 * ({@see AppClientRepository}). The client is found by its stored id only,
 * never by name.
 */
final class ClientProvisioner
{
    public const CLIENT_NAME = 'Stud.App';
    public const CLIENT_OWNER = 'Stud.App';
    /** Linked from "Entwickelt durch" on the core page "Drittanwendungen". */
    public const CLIENT_HOMEPAGE = 'https://studapp2.de';
    public const CLIENT_DESCRIPTION = 'Mobile apps. Managed by the app-connect plugin. Please do not edit it here.';

    public function __construct(private readonly Settings $settings)
    {
    }

    /**
     * Reuses the stored client (lifting a revocation, bringing name, owner,
     * homepage and description up to date, giving it a secret if it has none)
     * or creates a new client. Leaves the switch alone: it runs when root switched it on in
     * the configuration.
     */
    public function provision(string $baseUrl): string
    {
        // Switching on happens in root's request, so its address is trusted;
        // later requests may carry any Host header.
        if (self::isBaseUrl($baseUrl)) {
            $this->settings->set(Settings::BASE_URL, rtrim($baseUrl, '/'));
        }
        $client = $this->storedClient();
        if ($client !== null) {
            $client->revoked = 0;
            $client->name = self::CLIENT_NAME;
            $client->owner = self::CLIENT_OWNER;
            $client->homepage = self::CLIENT_HOMEPAGE;
            $client->description = self::CLIENT_DESCRIPTION;
            if (!$client->confidential()) {
                $client->secret = self::unknownSecret();
            }
            if ($client->isDirty()) {
                $client->store();
            }
            EventLog::record(EventLog::CLIENT_REUSE, 'client ' . $client->id);
        } else {
            $client = Client::createClient(
                self::CLIENT_NAME,
                DiscoveryBuilder::REDIRECT_URI,
                true,
                self::CLIENT_OWNER,
                self::CLIENT_HOMEPAGE,
                self::CLIENT_DESCRIPTION,
                null
            );
            $this->settings->set(Settings::OAUTH_CLIENT_ID, (string) $client->id);
            EventLog::record(EventLog::CLIENT_CREATE, 'client ' . $client->id);
        }
        EventLog::record(EventLog::ENABLE);
        return (string) $client->id;
    }

    /**
     * The hash of a random secret that is kept nowhere. With it the core's
     * token endpoint refuses the app client by itself.
     */
    public static function unknownSecret(): string
    {
        return password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
    }

    /**
     * Revokes the client, not deleting it, so existing app tokens stop working
     * and a later switch-on can reuse it.
     */
    public function revoke(): void
    {
        $client = $this->storedClient();
        if ($client !== null && (int) $client->revoked === 0) {
            $client->revoked = 1;
            $client->store();
        }
        EventLog::record(EventLog::DISABLE);
    }

    public static function isBaseUrl(mixed $value): bool
    {
        return is_string($value) && preg_match('~^https?://[^\s/?#@]+(/[^\s?#]*)?$~', $value) === 1;
    }

    /** The client the settings point to, if it still exists. */
    public function storedClient(): ?Client
    {
        $id = $this->settings->clientId();
        return $id !== null ? Client::find($id) : null;
    }
}
