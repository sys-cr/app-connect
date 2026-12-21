<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Account\AccountGate;
use AppConnect\Account\PrivilegedAccess;

/**
 * The rule all grants of the token endpoint share: whether an account may
 * hold tokens of the app.
 */
final class AccountRefusal
{
    public static function mayHoldTokens(?\User $user): bool
    {
        return AccountGate::mayUseApp($user) && PrivilegedAccess::allows($user);
    }

    private function __construct()
    {
    }
}
