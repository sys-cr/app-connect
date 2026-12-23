<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Devices;

use AppConnect\Attestation\DeviceKey;

/**
 * Attested keys of browser sign-ins whose app registers the device only
 * afterwards (`POST devices`): kept by the access token id until then, at
 * most as long as that token lives (`app_connect_pending_attestations`).
 */
final class PendingAttestations
{
    public function store(string $accessTokenId, DeviceKey $key, int $expiresAt): void
    {
        $columns = $key->columns() + ['access_token_id' => $accessTokenId, 'expires_at' => $expiresAt];
        $names = array_keys($columns);
        \DBManager::get()->execute(
            'REPLACE INTO `app_connect_pending_attestations` (`' . implode('`, `', $names) . '`) VALUES ('
                . implode(', ', array_fill(0, count($names), '?')) . ')',
            array_values($columns)
        );
    }

    /** The key waiting for $accessTokenId, removed from the table; null when there is none. */
    public function take(string $accessTokenId, int $now): ?DeviceKey
    {
        $db = \DBManager::get();
        $row = $db->fetchOne(
            'SELECT * FROM `app_connect_pending_attestations` WHERE `access_token_id` = ? AND `expires_at` >= ?',
            [$accessTokenId, $now]
        );
        if ($row === []) {
            return null;
        }
        $db->execute('DELETE FROM `app_connect_pending_attestations` WHERE `access_token_id` = ?', [$accessTokenId]);
        return DeviceKey::fromColumns($row);
    }

    /** Deletes what expired; returns how many. */
    public function purge(int $now): int
    {
        return (int) \DBManager::get()->execute('DELETE FROM `app_connect_pending_attestations` WHERE `expires_at` < ?', [$now]);
    }
}
