<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/** Without the core's OAuth2 keys the app connection cannot be switched on (#50). */
final class CoreKeysTest extends E2ETestCase
{
    public function testTheConnectionStaysOffWhileAKeyIsMissing(): void
    {
        self::helper('config', 'APP_CONNECT_ENABLED', 'false');
        self::hideCoreKey(true);
        try {
            self::assertFalse(self::helper('config', 'APP_CONNECT_ENABLED', 'true')['enabled'], 'refused without the public key');
        } finally {
            self::hideCoreKey(false);
        }

        self::assertTrue(self::helper('config', 'APP_CONNECT_ENABLED', 'true')['enabled'], 'on again with the key back');
        self::assertSame(200, self::request('GET', self::url('jsonapi.php/v1/app-connect/discovery'))->status);
        self::pair(self::AUTOR);
    }
}
