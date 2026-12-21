<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Account;

/**
 * Why an account may not use the app, as the error code the apps know. The
 * JSON:API gate answers with it, and the token endpoint adds it to the
 * OAuth2 error, so the app shows the same notice wherever the refusal
 * reaches it.
 */
final class AccessRefusal
{
    /** root has blocked the person for the app ({@see AppBlockList}). */
    public const BLOCKED = 'app-connect-access-blocked';
    /** The operator keeps admin and root out of the app ({@see PrivilegedAccess}). */
    public const PRIVILEGED = 'app-connect-access-privileged';

    /**
     * The code for $user, null when neither rule applies. Other reasons, such
     * as a locked or expired account, get no code: the app has no separate
     * notice for them.
     */
    public static function codeFor(?\User $user): ?string
    {
        if ($user === null) {
            return null;
        }
        return self::code(AppBlockList::isBlocked((string) $user->id), PrivilegedAccess::allows($user));
    }

    /** The rule itself: a block of the person comes before the rule for the role. */
    public static function code(bool $blocked, bool $roleAllowed): ?string
    {
        return match (true) {
            $blocked => self::BLOCKED,
            !$roleAllowed => self::PRIVILEGED,
            default => null,
        };
    }

    private function __construct()
    {
    }
}
