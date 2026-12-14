<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

use AppConnect\Account\AppBlockList;
use AppConnect\Attribution;
use AppConnect\Runtime;

/**
 * Admin → System → "Stud.App", for root: the people blocked for the app.
 * Blocking ends the person's app access at once; Stud.IP in the browser
 * stays open to them.
 *
 * Trails passes the undeclared properties to the view. The core's
 * Trails\Controller does not allow them, so from PHP 8.2 on the attribute
 * is needed here; declaring them instead would hide them from the view.
 */
#[\AllowDynamicProperties]
class ManageController extends PluginController
{
    public function before_filter(&$action, &$args)
    {
        parent::before_filter($action, $args);
        $this->response->add_header('X-Frame-Options', 'DENY');
        $this->response->add_header('Content-Security-Policy', "frame-ancestors 'none'");
        $GLOBALS['perm']->check('root');
        if (Navigation::hasItem(AppConnect::ADMIN_NAVIGATION_PATH)) {
            Navigation::activateItem(AppConnect::ADMIN_NAVIGATION_PATH);
        }
        PageLayout::setTitle($this->_('Stud.App'));
        Attribution::addToHelpbar();
    }

    public function blocked_action()
    {
        $this->entries = AppBlockList::all();
        $this->search = QuickSearch::get('user_id', new StandardSearch('user_id'))->render();
    }

    public function block_action()
    {
        CSRFProtection::verifyUnsafeRequest();
        $user = User::find(Request::option('user_id'));
        if ($user === null || $user->id === 'nobody') {
            PageLayout::postError(htmlReady($this->_('Wählen Sie eine Person aus der Suche aus.')));
        } elseif (AppBlockList::block(
            (string) $user->id,
            (string) User::findCurrent()?->id,
            (string) Runtime::settings()->clientId(),
            time()
        )) {
            PageLayout::postSuccess(htmlReady(sprintf(
                $this->_('%s ist für die App gesperrt. Verbundene Geräte sind getrennt; Stud.IP im Browser bleibt nutzbar.'),
                $user->getFullName()
            )));
        } else {
            PageLayout::postInfo(htmlReady(sprintf($this->_('%s ist bereits für die App gesperrt.'), $user->getFullName())));
        }
        $this->back($user?->id);
    }

    public function unblock_action($userId = null)
    {
        CSRFProtection::verifyUnsafeRequest();
        $user = User::find((string) $userId);
        if (AppBlockList::unblock((string) $userId)) {
            PageLayout::postSuccess(htmlReady(sprintf(
                $this->_('%s kann die App wieder nutzen und muss sie neu verbinden.'),
                $user?->getFullName() ?? (string) $userId
            )));
        }
        $this->back($user?->id);
    }

    /** Back to where the action was started: the person's admin page or the block list. */
    private function back(?string $userId): void
    {
        $return = Request::option('return');
        if ($return === 'user' && $userId !== null) {
            $this->redirect(URLHelper::getURL('dispatch.php/admin/user/edit/' . $userId));
        } else {
            $this->redirect('manage/blocked');
        }
    }
}
