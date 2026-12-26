<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * Uninstalling and installing again in a real Stud.IP. The name puts the
 * test last, because it removes the app client and every connection.
 */
final class ZMigrationsTest extends E2ETestCase
{
    public function testEveryMigrationGoesBackAndForthAgain(): void
    {
        $installed = self::helper('schema');

        self::helper('migrate-all', 'down');
        self::assertSame(['tables' => [], 'config' => []], self::helper('schema'), 'nothing is left after the way back');

        self::helper('migrate-all', 'up');
        self::assertSame($installed, self::helper('schema'), 'everything is as before');

        self::helper('setup');
        $tokens = self::pair('e2e_autor');
        self::assertSame(200, self::me($tokens['access_token'])->status, 'a fresh installation connects');
    }
}
