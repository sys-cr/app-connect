<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Account;

use AppConnect\Devices\DeviceService;
use AppConnect\Devices\TokenLedger;
use AppConnect\Runtime;

/**
 * Changes of an account that end every app connection of the person:
 *
 * - a new password in Stud.IP, as the connection mail advises it after a
 *   suspicion. A password kept outside Stud.IP (LDAP, Shibboleth) changes
 *   without Stud.IP learning of it;
 * - the account may not use the app any more ({@see AccountGate}), for
 *   example because it was locked. Revoked tokens are refused by the core
 *   itself, so this holds as well where the plugin sees no request
 *   ({@see AppRequestGate}). An expiry date passes without a change; there
 *   the gate and the refresh refuse.
 *
 * The core stores all of these like any other column of the account: the
 * change is noted before the account is stored and acted on after.
 */
final class AccountChange
{
    /** Columns that decide, besides the password, whether an account may use the app. */
    private const ACCESS_COLUMNS = ['locked', 'perms', 'validation_key'];

    /** @var array<string, bool> people whose changed account is being stored, true when their connections end in any case */
    private static array $pending = [];

    /** Before the account is stored: notes a change that may end the connections. */
    public static function willUpdate(mixed $user): void
    {
        if (!$user instanceof \User) {
            return;
        }
        $newPassword = $user->isFieldDirty('password');
        foreach (self::ACCESS_COLUMNS as $column) {
            if ($newPassword || $user->isFieldDirty($column)) {
                self::$pending[(string) $user->id] = $newPassword;
                return;
            }
        }
    }

    /** After the account is stored: ends the connections of a noted person. */
    public static function didUpdate(mixed $user): void
    {
        if (!$user instanceof \User || !isset(self::$pending[(string) $user->id])) {
            return;
        }
        $userId = (string) $user->id;
        $endsAnyway = self::$pending[$userId];
        unset(self::$pending[$userId]);
        try {
            if (!$endsAnyway && AccountGate::mayUseApp($user)) {
                return;
            }
            $clientId = Runtime::settings()->clientId();
            if ($clientId !== null) {
                (new DeviceService(new TokenLedger(), $clientId))->endEverything($userId);
            }
        } catch (\Throwable $exception) {
            error_log('app-connect: connections not ended after a change of the account (' . get_class($exception) . ')');
        }
    }

    private function __construct()
    {
    }
}
