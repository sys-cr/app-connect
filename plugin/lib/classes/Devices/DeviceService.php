<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Devices;

use AppConnect\Attestation\AttestationRefused;
use AppConnect\Attestation\DeviceKey;

/**
 * Connected devices: connect, list, remove, end. Every operation is limited
 * to one user; revoking one device never touches the lineage of another.
 * Moving a device along its lineage on refresh is {@see TokenLineage}.
 */
final class DeviceService
{
    public const VIA_PAIRING = 'pairing';
    public const VIA_BROWSER = 'browser';

    public function __construct(private readonly TokenLedger $ledger, private readonly string $clientId)
    {
    }

    /**
     * Records a new connection, with the key the app attested if any. An
     * active row of the same user and device id is revoked first, so
     * reconnecting an installation replaces it.
     */
    public function connect(
        string $userId,
        DeviceInput $device,
        string $via,
        string $accessTokenId,
        ?string $refreshTokenId,
        ?DeviceKey $key = null
    ): DeviceRecord {
        foreach ($this->activeRows($userId, $device->deviceId) as $previous) {
            // Same lock order as a refresh: device row first.
            if ($this->ledger->lockDeviceRow((int) $previous->id, $userId)) {
                $this->revoke($previous, $accessTokenId);
            }
        }
        $now = time();
        $row = new DeviceRecord();
        $row->setData([
            'device_id' => $device->deviceId,
            'user_id' => $userId,
            'name' => $device->name,
            'platform' => $device->platform,
            'paired_via' => $via,
            'access_token_id' => $accessTokenId,
            'refresh_token_id' => $refreshTokenId,
            'bound_at' => $now,
            'paired_at' => $now,
            'revoked_at' => null,
        ] + ($key !== null ? $key->columns() : []));
        $row->store();
        return $row;
    }

    /**
     * Registration after a browser sign-in: binds the lineage of the calling
     * access token, with the key the app attested at the code exchange.
     * Returns null when that token is already bound, also by a request with
     * the same token that ran at the same time. With $keyRequired (the mode
     * enforce) a sign-in without an attested key is refused.
     *
     * @throws AttestationRefused when a key is required and there is none
     */
    public function registerBrowserSignIn(string $userId, string $accessTokenId, DeviceInput $device, bool $keyRequired = false): ?DeviceRecord
    {
        return $this->locked(function () use ($userId, $accessTokenId, $device, $keyRequired): ?DeviceRecord {
            $this->ledger->lockAccessToken($accessTokenId);
            return $this->bindSignIn($userId, $accessTokenId, $device, $keyRequired);
        });
    }

    private function bindSignIn(string $userId, string $accessTokenId, DeviceInput $device, bool $keyRequired): ?DeviceRecord
    {
        if (DeviceRecord::countBySQL('`access_token_id` = ?', [$accessTokenId]) > 0) {
            return null;
        }
        $refreshTokenId = $this->ledger->refreshTokenFor($accessTokenId);
        if ($refreshTokenId !== null && DeviceRecord::countBySQL('`refresh_token_id` = ?', [$refreshTokenId]) > 0) {
            return null;
        }
        $key = (new PendingAttestations())->take($accessTokenId, time());
        if ($key === null && $keyRequired) {
            throw new AttestationRefused(AttestationRefused::REQUIRED);
        }
        return $this->connect($userId, $device, self::VIA_BROWSER, $accessTokenId, $refreshTokenId, $key);
    }

    /**
     * Ends the lineage step a revocation request named: the device bound to
     * it, if any, is removed as on the page "Stud.App Verbindung" (with the
     * successors of a lineage refreshed at the core endpoint), and the pair
     * itself is revoked either way. Revoking a pair that is revoked already
     * changes nothing.
     */
    public function revokePair(string $accessTokenId, ?string $refreshTokenId): void
    {
        $this->locked(function () use ($accessTokenId, $refreshTokenId): void {
            $rowId = $this->ledger->lockDeviceRowByPair($accessTokenId, $refreshTokenId);
            $row = $rowId !== null ? DeviceRecord::find($rowId) : null;
            if ($row !== null) {
                $this->revoke($row);
            }
            $this->ledger->revokeLineageStep($accessTokenId, $refreshTokenId);
        });
    }

    /**
     * Ends every connection of the app client: all devices of all people
     * count as removed and all their tokens are revoked. Returns the number
     * of devices that were still connected.
     */
    public function endAll(): int
    {
        $db = \DBManager::get();
        $count = (int) $db->fetchColumn('SELECT COUNT(*) FROM `app_connect_devices` WHERE `revoked_at` IS NULL');
        $db->execute('UPDATE `app_connect_devices` SET `revoked_at` = ? WHERE `revoked_at` IS NULL', [time()]);
        $this->ledger->revokeClient($this->clientId);
        return $count;
    }

    /** @return list<DeviceRecord> active devices, newest first */
    public function activeDevices(string $userId): array
    {
        return DeviceRecord::findBySQL('`user_id` = ? AND `revoked_at` IS NULL ORDER BY `paired_at` DESC', [$userId]);
    }

    /** Whether the person still has a connection to end: a device or a sign-in without one. */
    public function hasConnections(string $userId): bool
    {
        return $this->activeDevices($userId) !== [] || $this->unassignedTokens($userId) !== [];
    }

    /**
     * Ends every connection of the person: all devices, all sign-ins
     * without one and an open pairing code. Returns the number of devices
     * that were still connected.
     */
    public function endEverything(string $userId): int
    {
        $count = 0;
        foreach ($this->activeDevices($userId) as $device) {
            $count += $this->remove($userId, (int) $device->id) ? 1 : 0;
        }
        $this->endUnassigned($userId);
        (new \AppConnect\Pairing\PairingService())->discard($userId);
        return $count;
    }

    /** Removes one of the user's own devices. False when it is not theirs or already removed. */
    public function remove(string $userId, int $rowId): bool
    {
        return $this->locked(function () use ($userId, $rowId): bool {
            if (!$this->ledger->lockDeviceRow($rowId, $userId)) {
                return false;
            }
            $row = DeviceRecord::find($rowId);
            if ($row === null) {
                return false;
            }
            $this->revoke($row);
            return true;
        });
    }

    /**
     * Sign-ins of the app client that belong to no active device, e.g. after
     * an interrupted registration.
     *
     * @return list<string> access token ids
     */
    public function unassignedTokens(string $userId): array
    {
        $bound = [];
        foreach ($this->activeDevices($userId) as $row) {
            $bound[] = (string) $row->access_token_id;
        }
        return array_values(array_diff($this->ledger->validAccessTokens($userId, $this->clientId), $bound));
    }

    /** Ends every sign-in of the app client that belongs to no active device. */
    public function endUnassigned(string $userId): int
    {
        $tokens = $this->unassignedTokens($userId);
        foreach ($tokens as $accessTokenId) {
            $this->ledger->revokeLineageStep($accessTokenId);
        }
        return count($tokens);
    }

    /**
     * Revokes the bound pair. If the lineage was broken anyway (bound refresh
     * token revoked, row still active, e.g. by a refresh at the core endpoint
     * before that was refused), the current tokens cannot be told apart, so
     * every valid sign-in of the person that belongs to no active device is
     * ended too: more rather than fewer. Only the sign-in that is being
     * connected right now ($connecting) stays.
     */
    private function revoke(DeviceRecord $row, ?string $connecting = null): void
    {
        $accessTokenId = (string) $row->access_token_id;
        $refreshTokenId = $row->refresh_token_id !== null ? (string) $row->refresh_token_id : null;
        if ($refreshTokenId !== null && $this->ledger->lockRefreshTokenIsRevoked($refreshTokenId)) {
            foreach (array_diff($this->unassignedTokens((string) $row->user_id), [$connecting]) as $unbound) {
                $this->ledger->revokeLineageStep($unbound);
            }
        }
        $this->ledger->revokeLineageStep($accessTokenId, $refreshTokenId);
        $row->revoked_at = time();
        $row->store();
    }

    /**
     * Runs $work in a transaction, or in the caller's if one is open
     * already (pairing connects inside its own).
     *
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    private function locked(\Closure $work): mixed
    {
        $db = \DBManager::get();
        if ($db->inTransaction()) {
            return $work();
        }
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (\Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
    }

    /** @return list<DeviceRecord> */
    private function activeRows(string $userId, string $deviceId): array
    {
        return DeviceRecord::findBySQL(
            '`user_id` = ? AND `device_id` = ? AND `revoked_at` IS NULL',
            [$userId, $deviceId]
        );
    }
}
