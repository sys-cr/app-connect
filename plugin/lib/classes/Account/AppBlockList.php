<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Account;

use AppConnect\Audit\EventLog;
use AppConnect\Devices\DeviceService;
use AppConnect\Devices\TokenLedger;

/**
 * People root has shut out of the app. A blocked person keeps using Stud.IP
 * in the browser; only the app is closed to them. Blocking ends at once
 * everything the app holds: connected devices with their tokens, tokens not
 * bound to a device, an open pairing code; with the calendar key switched
 * on, also the person's calendar key, which the app may have read. From
 * then on {@see AccountGate}
 * refuses pairing, token refresh and the web login, and the JSON:API
 * refuses any token of the app client for the person
 * ({@see AppRequestGate}).
 */
final class AppBlockList
{
    public static function isBlocked(string $userId): bool
    {
        return $userId !== '' && (bool) \DBManager::get()->fetchColumn(
            'SELECT 1 FROM `app_connect_blocked_users` WHERE `user_id` = ?',
            [$userId]
        );
    }

    /**
     * Blocks $userId and ends their app access; false when they were blocked already.
     *
     * @param string $clientId the app client, to find tokens not bound to a device
     * @param bool $resetCalendarKey whether the app hands out calendar keys, so the person's key is reset as well
     */
    public static function block(string $userId, string $blockedBy, string $clientId, int $now, bool $resetCalendarKey = false): bool
    {
        if ($userId === '' || self::isBlocked($userId)) {
            return false;
        }
        \DBManager::get()->execute(
            'INSERT INTO `app_connect_blocked_users` (`user_id`, `blocked_by`, `blocked_at`) VALUES (?, ?, ?)',
            [$userId, $blockedBy, $now]
        );
        self::endAccess($userId, $clientId);
        if ($resetCalendarKey && \IcalExport::getKeyByUser($userId)) {
            \IcalExport::deleteKey($userId);
        }
        EventLog::recordAbout(EventLog::USER_BLOCK, $userId);
        return true;
    }

    /** Lets $userId use the app again; false when they were not blocked. */
    public static function unblock(string $userId): bool
    {
        $removed = (int) \DBManager::get()->execute(
            'DELETE FROM `app_connect_blocked_users` WHERE `user_id` = ?',
            [$userId]
        );
        if ($removed === 0) {
            return false;
        }
        EventLog::recordAbout(EventLog::USER_UNBLOCK, $userId);
        return true;
    }

    /**
     * Everyone blocked, newest first.
     *
     * @return list<array{user_id: string, blocked_by: string, blocked_at: int}>
     */
    public static function all(): array
    {
        return array_map(static fn (array $row): array => [
            'user_id' => (string) $row['user_id'],
            'blocked_by' => (string) $row['blocked_by'],
            'blocked_at' => (int) $row['blocked_at'],
        ], \DBManager::get()->fetchAll(
            'SELECT `user_id`, `blocked_by`, `blocked_at` FROM `app_connect_blocked_users` ORDER BY `blocked_at` DESC'
        ));
    }

    /**
     * The entry of $userId, for the data export.
     *
     * @return list<array<string, mixed>>
     */
    public static function exportRows(string $userId): array
    {
        return \DBManager::get()->fetchAll(
            'SELECT `user_id`, `blocked_at` FROM `app_connect_blocked_users` WHERE `user_id` = ?',
            [$userId]
        );
    }

    /** A deleted account leaves no entry behind, neither as blocked person nor as the one who blocked. */
    public static function forgetUser(string $userId): void
    {
        $db = \DBManager::get();
        $db->execute('DELETE FROM `app_connect_blocked_users` WHERE `user_id` = ?', [$userId]);
        $db->execute('UPDATE `app_connect_blocked_users` SET `blocked_by` = ? WHERE `blocked_by` = ?', ['', $userId]);
    }

    private static function endAccess(string $userId, string $clientId): void
    {
        (new DeviceService(new TokenLedger(), $clientId))->endEverything($userId);
    }

    private function __construct()
    {
    }
}
