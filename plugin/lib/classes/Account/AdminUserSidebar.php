<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Account;

use AppConnect\Translation;

/**
 * Admin → Benutzer → "Person verwalten": root finds blocking and unblocking
 * for the app next to the core's own actions ("Aktionen für …"). The core
 * builds that sidebar on SidebarWillRender, in an observer it registers
 * after the plugins are loaded; the plugin's observer is therefore added
 * only once the page starts rendering, so it runs after the core's and
 * finds the widget.
 */
final class AdminUserSidebar
{
    /** The core's widget with the actions for the person. */
    public const WIDGET = 'user_actions';

    private const PAGE = '~/dispatch\.php/admin/user/(?:edit|activities)/([0-9a-f]{32})(?:[/?#]|$)~';

    /** The person whose admin page the path shows, null on other pages. */
    public static function userIdOf(string $path): ?string
    {
        return preg_match(self::PAGE, $path, $match) === 1 ? $match[1] : null;
    }

    /** @param \Closure(string, array<string, string>): string $url link into the plugin */
    public static function register(\Closure $url): void
    {
        $userId = self::userIdOf(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '');
        if ($userId === null) {
            return;
        }
        \NotificationCenter::on('PageWillRender', static function () use ($userId, $url): void {
            \NotificationCenter::on('SidebarWillRender', static function ($event, $sidebar) use ($userId, $url): void {
                self::addTo($sidebar, $userId, $url);
            });
        });
    }

    /** @param \Closure(string, array<string, string>): string $url */
    private static function addTo(mixed $sidebar, string $userId, \Closure $url): void
    {
        if (!$sidebar instanceof \Sidebar || !$sidebar->hasWidget(self::WIDGET)) {
            return;
        }
        $actions = $sidebar->getWidget(self::WIDGET);
        if (AppBlockList::isBlocked($userId)) {
            $actions->addLink(
                Translation::text('Stud.App-Sperre aufheben'),
                $url('manage/unblock/' . $userId, ['return' => 'user']),
                \Icon::create('lock-unlocked'),
                ['data-confirm' => Translation::text('Die Person kann die App danach wieder verbinden. Fortfahren?')]
            )->asButton();
        } else {
            $actions->addLink(
                Translation::text('Für die Stud.App sperren'),
                $url('manage/block', ['user_id' => $userId, 'return' => 'user']),
                \Icon::create('lock-locked'),
                ['data-confirm' => Translation::text('Alle Geräte dieser Person werden getrennt, und sie kann die App nicht mehr nutzen, bis Sie die Sperre aufheben. Stud.IP im Browser bleibt nutzbar. Fortfahren?')]
            )->asButton();
        }
    }

    private function __construct()
    {
    }
}
