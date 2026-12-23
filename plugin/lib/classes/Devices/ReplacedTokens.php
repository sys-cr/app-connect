<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Devices;

/**
 * The refresh tokens a device used up, so a used-up token that comes back
 * can be traced to its connection. The app client is public; a refresh
 * token that is presented again points to a copy of it (RFC 9700, section
 * 4.14.2), and the connection is ended. Within {@see GRACE_SECONDS} of the
 * refresh a repeat counts as the app retrying after a lost answer. The rows
 * hold only token and row ids and go a month after the refresh, with the
 * lifetime of a refresh token.
 */
final class ReplacedTokens
{
    public const GRACE_SECONDS = 60;
    public const KEEP_SECONDS = 31 * 86400;

    public function record(string $refreshTokenId, int $deviceRowId, int $now): void
    {
        \DBManager::get()->execute(
            'INSERT IGNORE INTO `app_connect_replaced_tokens` (`refresh_token_id`, `device_row_id`, `replaced_at`) VALUES (?, ?, ?)',
            [$refreshTokenId, $deviceRowId, $now]
        );
    }

    /** @return array{device_row_id: int, replaced_at: int}|null */
    public function find(string $refreshTokenId): ?array
    {
        $row = \DBManager::get()->fetchOne(
            'SELECT `device_row_id`, `replaced_at` FROM `app_connect_replaced_tokens` WHERE `refresh_token_id` = ?',
            [$refreshTokenId]
        );
        if (!is_array($row) || $row === []) {
            return null;
        }
        return ['device_row_id' => (int) $row['device_row_id'], 'replaced_at' => (int) $row['replaced_at']];
    }

    /** Whether a used-up token that came back at $now is a copy rather than the app retrying. */
    public static function isReuse(int $replacedAt, int $now): bool
    {
        return $now - $replacedAt > self::GRACE_SECONDS;
    }

    public function purge(int $now): int
    {
        return (int) \DBManager::get()->execute(
            'DELETE FROM `app_connect_replaced_tokens` WHERE `replaced_at` < ?',
            [$now - self::KEEP_SECONDS]
        );
    }
}
