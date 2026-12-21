<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Logo;

use AppConnect\Http\RequestTarget;
use AppConnect\Runtime;
use AppConnect\Translation;

/**
 * Admin → System → Konfiguration: root finds the logo of the app next to the
 * section "Stud.App". The core's configuration knows only text, numbers and
 * switches, so the upload opens from the sidebar in a dialog.
 */
final class ConfigurationSidebar
{
    public const WIDGET = 'app_connect_logo';

    private const PAGE = '~/dispatch\.php/admin/configuration(?:/configuration)?/?$~';

    /** Whether the path is the global configuration, the page that lists the section. */
    public static function isConfiguration(string $path): bool
    {
        return preg_match(self::PAGE, $path) === 1;
    }

    /** @param \Closure(string): string $url link into the plugin */
    public static function register(\Closure $url): void
    {
        if (!self::isConfiguration(RequestTarget::current()->path()) || !Runtime::settings()->isConnected()) {
            return;
        }
        \NotificationCenter::on('SidebarWillRender', static function ($event, $sidebar) use ($url): void {
            if (!$sidebar instanceof \Sidebar || $sidebar->hasWidget(self::WIDGET)) {
                return;
            }
            $actions = new \ActionsWidget();
            $actions->setTitle(Translation::text('Stud.App'));
            $actions->addLink(
                Translation::text('Logo für die App verwalten'),
                $url('logo/index'),
                \Icon::create('upload')
            )->asDialog('size=auto');
            $sidebar->addWidget($actions, self::WIDGET);
        });
    }

    private function __construct()
    {
    }
}
