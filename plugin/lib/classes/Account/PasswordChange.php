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
 * A new password in Stud.IP ends every app connection of the person, as the
 * connection mail advises it after a suspicion. The core stores the
 * password like any other column of the account: the change is noted
 * before the account is stored and acted on after. A password kept outside
 * Stud.IP (LDAP, Shibboleth) changes without Stud.IP learning of it.
 */
final class PasswordChange
{
    /** @var array<string, true> people whose new password is being stored */
    private static array $pending = [];

    /** Before the account is stored: notes a changed password. */
    public static function willUpdate(mixed $user): void
    {
        if ($user instanceof \User && $user->isFieldDirty('password')) {
            self::$pending[(string) $user->id] = true;
        }
    }

    /** After the account is stored: ends the connections of a noted person. */
    public static function didUpdate(mixed $user): void
    {
        if (!$user instanceof \User || !isset(self::$pending[(string) $user->id])) {
            return;
        }
        $userId = (string) $user->id;
        unset(self::$pending[$userId]);
        try {
            $clientId = Runtime::settings()->clientId();
            if ($clientId !== null) {
                (new DeviceService(new TokenLedger(), $clientId))->endEverything($userId);
            }
        } catch (\Throwable $exception) {
            error_log('app-connect: connections not ended after a password change (' . get_class($exception) . ')');
        }
    }

    private function __construct()
    {
    }
}
