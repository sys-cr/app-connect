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
 * 4.14.2), and the connection is ended. As long as nobody has used the
 * tokens issued for it, a repeat is the app that never got the answer, and it
 * may refresh again ({@see TokenLineage::unclaimedPair}). Once they are used,
 * a repeat within {@see GRACE_SECONDS} of the refresh is refused without
 * ending the connection. The rows hold only token and row ids and go a month
 * after the refresh, with the lifetime of a refresh token.
 */
final class ReplacedTokens
{
    public const GRACE_SECONDS = 60;
    public const KEEP_SECONDS = 31 * 86400;

    public function record(string $refreshTokenId, int $deviceRowId, int $now): void
    {
        \DBManager::get()->execute(
            'INSERT IGNORE INTO `app_connect_replaced_tokens` (`refresh_token_id`, `device_row_id`, `replaced_at`, `successor_used`) VALUES (?, ?, ?, 0)',
            [$refreshTokenId, $deviceRowId, $now]
        );
    }

    /** @return array{device_row_id: int, replaced_at: int, successor_used: bool}|null */
    public function find(string $refreshTokenId): ?array
    {
        $row = \DBManager::get()->fetchOne(
            'SELECT `device_row_id`, `replaced_at`, `successor_used` FROM `app_connect_replaced_tokens` WHERE `refresh_token_id` = ?',
            [$refreshTokenId]
        );
        if (!is_array($row) || $row === []) {
            return null;
        }
        return [
            'device_row_id' => (int) $row['device_row_id'],
            'replaced_at' => (int) $row['replaced_at'],
            'successor_used' => (bool) $row['successor_used'],
        ];
    }

    /** Locks the row and tells whether the tokens issued for the used-up one were never used. */
    public function lockIsUnclaimed(string $refreshTokenId): bool
    {
        $used = \DBManager::get()->fetchColumn(
            'SELECT `successor_used` FROM `app_connect_replaced_tokens` WHERE `refresh_token_id` = ? FOR UPDATE',
            [$refreshTokenId]
        );
        return $used !== false && $used !== null && (int) $used === 0;
    }

    /** Notes that the device uses its current tokens, so it got the answer to every refresh before. */
    public function claim(int $deviceRowId): void
    {
        \DBManager::get()->execute(
            'UPDATE `app_connect_replaced_tokens` SET `successor_used` = 1 WHERE `device_row_id` = ? AND `successor_used` = 0',
            [$deviceRowId]
        );
    }

    /** The same for the device whose current access token is $accessTokenId; writes only when there is something to note. */
    public function claimByAccessToken(string $accessTokenId): void
    {
        $rowId = \DBManager::get()->fetchColumn(
            'SELECT `d`.`id` FROM `app_connect_devices` `d`
               JOIN `app_connect_replaced_tokens` `t` ON `t`.`device_row_id` = `d`.`id`
              WHERE `d`.`access_token_id` = ? AND `d`.`revoked_at` IS NULL AND `t`.`successor_used` = 0 LIMIT 1',
            [$accessTokenId]
        );
        if ($rowId !== false && $rowId !== null) {
            $this->claim((int) $rowId);
        }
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
