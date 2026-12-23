<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/** {@see ChallengeStore} in `app_connect_attestation_challenges`; one statement marks a challenge used. */
final class DatabaseChallengeStore extends ChallengeStore
{
    public function purge(int $now): int
    {
        return (int) \DBManager::get()->execute(
            'DELETE FROM `app_connect_attestation_challenges` WHERE `expires_at` < ?',
            [$now]
        );
    }

    protected function store(string $hash, int $expiresAt): void
    {
        \DBManager::get()->execute(
            'INSERT INTO `app_connect_attestation_challenges` (`challenge_hash`, `expires_at`) VALUES (?, ?)',
            [$hash, $expiresAt]
        );
    }

    protected function markUsed(string $hash, int $now): bool
    {
        return (int) \DBManager::get()->execute(
            'UPDATE `app_connect_attestation_challenges` SET `used_at` = ?
              WHERE `challenge_hash` = ? AND `used_at` IS NULL AND `expires_at` >= ?',
            [$now, $hash, $now]
        ) === 1;
    }
}
