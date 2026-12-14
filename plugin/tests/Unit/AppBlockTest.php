<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Account\AdminUserSidebar;
use PHPUnit\Framework\TestCase;

/** Where root blocks a person for the app, and where the block takes effect. */
final class AppBlockTest extends TestCase
{
    public function testTheSidebarActionAppearsOnlyOnThePersonsAdminPage(): void
    {
        $id = str_repeat('ab', 16);
        self::assertSame($id, AdminUserSidebar::userIdOf('/studip/dispatch.php/admin/user/edit/' . $id));
        self::assertSame($id, AdminUserSidebar::userIdOf('/dispatch.php/admin/user/edit/' . $id . '?cid='));
        self::assertSame($id, AdminUserSidebar::userIdOf('/dispatch.php/admin/user/activities/' . $id));
        self::assertNull(AdminUserSidebar::userIdOf('/dispatch.php/admin/user/edit/' . $id . 'x'));
        self::assertNull(AdminUserSidebar::userIdOf('/dispatch.php/admin/user/'));
        self::assertNull(AdminUserSidebar::userIdOf('/dispatch.php/profile?username=x'));
    }

    /** The plugin looks at every JSON:API request; it must answer before the core does. */
    public function testThePluginAppliesTheGate(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../AppConnect.php');
        self::assertStringContainsString('AppRequestGate::apply();', $source);
    }
}
