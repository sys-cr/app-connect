<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Account;

use AppConnect\Settings\OperatorConfig;

/**
 * Whether a privileged account (admin, root) may use the app at all. The
 * operator switch APP_CONNECT_WEB_LOGIN_PRIVILEGED governs it: off (the
 * default) keeps admin and root out of the app entirely. The profile entry
 * "Stud.App Verbindung" is then hidden, pairing is refused, and the web
 * login from the app stays blocked; these accounts sign in on the web as
 * usual. On, they connect and use the web login like anyone else.
 *
 * One source of truth for the role rule; {@see WebSignIn::roleMayUseWebLogin}
 * delegates here so web login and pairing never drift apart.
 */
final class PrivilegedAccess
{
    /** The privileged roles the switch gates. */
    private const PRIVILEGED_ROLES = ['admin', 'root'];

    /**
     * Whether a role may use the app given the operator's setting. Non
     * privileged roles always may; admin and root only when privileged
     * accounts are allowed.
     */
    public static function roleMayUse(string $perms, bool $privilegedAllowed): bool
    {
        return $privilegedAllowed || !in_array($perms, self::PRIVILEGED_ROLES, true);
    }

    /** Reads the operator switch and applies the rule to a user. */
    public static function allows(?\User $user): bool
    {
        if ($user === null) {
            return false;
        }
        return self::roleMayUse((string) $user->perms, self::privilegedAllowed());
    }

    /** The operator switch APP_CONNECT_WEB_LOGIN_PRIVILEGED as a boolean. */
    public static function privilegedAllowed(): bool
    {
        return (bool) \Config::get()->getValue(OperatorConfig::WEB_LOGIN_PRIVILEGED);
    }

    private function __construct()
    {
    }
}
