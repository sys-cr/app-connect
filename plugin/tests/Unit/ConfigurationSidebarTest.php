<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Logo\ConfigurationSidebar;
use PHPUnit\Framework\TestCase;

/** The logo is offered on the global configuration and nowhere else. */
final class ConfigurationSidebarTest extends TestCase
{
    public function testOnlyTheGlobalConfigurationIsRecognised(): void
    {
        foreach (['/dispatch.php/admin/configuration', '/studip/dispatch.php/admin/configuration/configuration', '/dispatch.php/admin/configuration/configuration/'] as $path) {
            self::assertTrue(ConfigurationSidebar::isConfiguration($path), $path);
        }
        foreach (['/dispatch.php/admin/configuration/edit_configuration', '/dispatch.php/admin/configuration/user_configuration', '/dispatch.php/start', ''] as $path) {
            self::assertFalse(ConfigurationSidebar::isConfiguration($path), $path);
        }
    }
}
