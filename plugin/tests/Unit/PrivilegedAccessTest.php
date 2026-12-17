<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Account\PrivilegedAccess;
use PHPUnit\Framework\TestCase;

/**
 * The role rule behind APP_CONNECT_WEB_LOGIN_PRIVILEGED: it now gates the
 * whole app connection (profile entry, pairing) and the web login alike
 * (#60). Non privileged roles always may; admin and root only when the
 * operator allows privileged accounts.
 */
final class PrivilegedAccessTest extends TestCase
{
    public function testNonPrivilegedRolesMayRegardlessOfTheSwitch(): void
    {
        foreach (['user', 'autor', 'tutor', 'dozent'] as $perms) {
            self::assertTrue(PrivilegedAccess::roleMayUse($perms, false), $perms);
            self::assertTrue(PrivilegedAccess::roleMayUse($perms, true), $perms);
        }
    }

    public function testAdminAndRootNeedTheSwitch(): void
    {
        foreach (['admin', 'root'] as $perms) {
            self::assertFalse(PrivilegedAccess::roleMayUse($perms, false), $perms);
            self::assertTrue(PrivilegedAccess::roleMayUse($perms, true), $perms);
        }
    }

    public function testTheRuleMatchesTheWebLoginRule(): void
    {
        foreach (['user', 'autor', 'tutor', 'dozent', 'admin', 'root', ''] as $perms) {
            foreach ([false, true] as $allowed) {
                self::assertSame(
                    \AppConnect\WebLogin\WebSignIn::roleMayUseWebLogin($perms, $allowed),
                    PrivilegedAccess::roleMayUse($perms, $allowed),
                    "$perms / " . ($allowed ? 'allowed' : 'blocked')
                );
            }
        }
    }
}
