<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Settings;

use InvalidArgumentException;

/**
 * Typed access to the plugin settings. Only the keys in {@see self::KEYS} exist;
 * everything the discovery publishes is read through this class, never by
 * serialising the table.
 */
final class Settings
{
    public const ENABLED = 'enabled';
    public const PROFILE_ENTRY = 'profile_entry';
    public const PAIRING_ENABLED = 'pairing_enabled';
    public const STORE_LINKS = 'store_links';
    public const OAUTH_CLIENT_ID = 'oauth_client_id';
    public const INSTANCE = 'instance';
    public const BRANDING = 'branding';
    public const LINKS = 'links';
    public const PRIVACY_POLICY_URL = 'privacy_policy_url';
    public const INTERVALS = 'intervals';
    public const STATISTICS = 'statistics';
    public const FEATURES = 'features';
    /** Base URL recorded when root switched the app connection on. */
    public const BASE_URL = 'base_url';
    /** Secret of this installation that keys client addresses in the rate limit counters. */
    public const RATE_LIMIT_KEY = 'rate_limit_key';
    /** The operator's attestation switches: `mode` and `rkpOnly`. */
    public const ATTESTATION = 'attestation';
    /** Google's revocation list as the cron job last fetched it: `fetchedAt` and `serials`. */
    public const REVOCATION_LIST = 'attestation_revocation_list';

    /** The allowlist of setting keys. */
    public const KEYS = [
        self::ENABLED,
        self::PROFILE_ENTRY,
        self::PAIRING_ENABLED,
        self::STORE_LINKS,
        self::OAUTH_CLIENT_ID,
        self::INSTANCE,
        self::BRANDING,
        self::LINKS,
        self::PRIVACY_POLICY_URL,
        self::INTERVALS,
        self::STATISTICS,
        self::FEATURES,
        self::BASE_URL,
        self::RATE_LIMIT_KEY,
        self::ATTESTATION,
        self::REVOCATION_LIST,
    ];

    public function __construct(private readonly SettingsStore $store)
    {
    }

    public function get(string $key): mixed
    {
        $this->assertKnown($key);
        return $this->store->get($key);
    }

    public function set(string $key, mixed $value): void
    {
        $this->assertKnown($key);
        $this->store->set($key, $value);
    }

    public function isEnabled(): bool
    {
        return $this->store->get(self::ENABLED) === true;
    }

    /** The app connection is switched on and the app client exists. */
    public function isConnected(): bool
    {
        return $this->isEnabled() && $this->clientId() !== null;
    }

    /** A feature of the section "Stud.App" is on unless the operator switched it off. */
    public function isFeatureOn(string $feature): bool
    {
        return ($this->arrayValue(self::FEATURES)[$feature] ?? true) !== false;
    }

    public function isPairingEnabled(): bool
    {
        return $this->store->get(self::PAIRING_ENABLED) === true;
    }

    /** The profile entry is on unless the operator switched it off. */
    public function isProfileEntryEnabled(): bool
    {
        return $this->store->get(self::PROFILE_ENTRY) !== false;
    }

    /**
     * Whether the web login from the app is available: the app connection is
     * on, the app client exists and the operator did not switch it off.
     */
    public function isWebLoginEnabled(): bool
    {
        return $this->isConnected() && $this->isFeatureOn('webLogin');
    }

    /** off, observe or enforce; off unless the app connection is on. */
    public function attestationMode(): string
    {
        $mode = OperatorConfig::attestationMode($this->arrayValue(self::ATTESTATION)['mode'] ?? null);
        return $this->isConnected() ? $mode : 'off';
    }

    public function isAttestationRkpOnly(): bool
    {
        return ($this->arrayValue(self::ATTESTATION)['rkpOnly'] ?? false) === true;
    }

    public function clientId(): ?string
    {
        $id = $this->store->get(self::OAUTH_CLIENT_ID);
        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }

    /**
     * The secret that keys client addresses in the rate limit counters,
     * created on first use. It never leaves the plugin table.
     */
    public function rateLimitKey(): string
    {
        $key = $this->store->get(self::RATE_LIMIT_KEY);
        if (is_string($key) && preg_match('/^[0-9a-f]{64}$/', $key) === 1) {
            return $key;
        }
        $key = bin2hex(random_bytes(32));
        $this->store->set(self::RATE_LIMIT_KEY, $key);
        return $key;
    }

    /** @return array<string, mixed> */
    public function arrayValue(string $key): array
    {
        $value = $this->get($key);
        return is_array($value) ? $value : [];
    }

    public function stringValue(string $key): ?string
    {
        $value = $this->get($key);
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function assertKnown(string $key): void
    {
        if (!in_array($key, self::KEYS, true)) {
            throw new InvalidArgumentException('Unknown setting');
        }
    }
}
