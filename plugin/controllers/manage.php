<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

use AppConnect\Account\AppBlockList;
use AppConnect\Attestation\RevocationStore;
use AppConnect\Attribution;
use AppConnect\Devices\DeviceRetention;
use AppConnect\Help;
use AppConnect\OAuth2\CoreKeys;
use AppConnect\Runtime;
use AppConnect\Settings\Settings;
use AppConnect\Usage\ErrorLog;
use AppConnect\Usage\UsageReport;
use AppConnect\Usage\UsageRetention;
use AppConnect\Usage\UsageStore;

/**
 * Admin → System → "Stud.App", for root: the statistics of the app's
 * requests and the people blocked for the app. Blocking ends the person's
 * app access at once; Stud.IP in the browser stays open to them.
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

        $views = new ViewsWidget();
        $views->addLink($this->_('Statistik'), $this->url_for('manage/statistics'))
            ->setActive($action === 'statistics');
        $views->addLink($this->_('Fehler-Log'), $this->url_for('manage/errors'))
            ->setActive($action === 'errors');
        $views->addLink($this->_('Gesperrte Personen'), $this->url_for('manage/blocked'))
            ->setActive($action === 'blocked');
        Sidebar::get()->addWidget($views);

        // The same dialog as in the sidebar of the configuration.
        if (Runtime::settings()->isConnected()) {
            $actions = new ActionsWidget();
            $actions->addLink($this->_('Logo für die App verwalten'), $this->url_for('logo/index'), Icon::create('upload'))
                ->asDialog('size=auto');
            Sidebar::get()->addWidget($actions);
        }
        if (in_array($action, ['statistics', 'errors', 'blocked'], true)) {
            $this->postOperatorNotices();
        }
    }

    public function statistics_action()
    {
        $this->retention = UsageRetention::configured();
        $this->periods = UsageReport::periods($this->retention);
        $requested = Request::int('days', 30);
        $this->days = UsageReport::period($requested, $this->periods);
        $from = UsageStore::firstDay($this->days, new DateTimeImmutable('today'));
        $store = new UsageStore();
        $this->routes = $store->routes($from);
        $this->breakdown = $store->breakdown($from);
        $this->statuses = $store->statuses($from);
        $this->day_rows = UsageReport::byDay($store->days($from));
        $this->connected = $store->connectedDevices();
        $this->newly = $store->newlyPairedDevices($from);
        $this->newly_incomplete = $this->days > DeviceRetention::COMPLETE_DAYS;
        $this->total = array_sum(array_column($this->routes, 'calls'));
        $this->failed = array_sum(array_column($this->routes, 'errors'));
        $this->attestations = $store->attestations($from);
        $settings = Runtime::settings();
        $this->attestation_mode = $settings->attestationMode();
        $this->revocation_age = $this->attestation_mode !== 'off'
            ? (new RevocationStore($settings))->load()?->ageDays(time())
            : null;

        if ($this->periods !== []) {
            $select = new SelectWidget($this->_('Zeitraum'), $this->url_for('manage/statistics'), 'days');
            foreach ($this->periods as $period) {
                $select->addElement(new SelectElement(
                    (string) $period,
                    sprintf($this->_('Letzte %u Tage'), $period),
                    $period === $this->days
                ));
            }
            Sidebar::get()->addWidget($select);

            $export = new ExportWidget();
            $export->addLink(
                $this->_('Als CSV exportieren'),
                $this->url_for('manage/statistics_csv', ['days' => $this->days]),
                Icon::create('file-excel')
            );
            Sidebar::get()->addWidget($export);
        }
    }

    /**
     * The stored rows of the chosen period as CSV, in the format of the
     * core's exports: UTF-8 with BOM, semicolons, a header row.
     */
    public function statistics_csv_action()
    {
        $days = UsageReport::period(Request::int('days', 30), UsageReport::periods(UsageRetention::configured()));
        $today = new DateTimeImmutable('today');
        $from = UsageStore::firstDay($days, $today);
        $this->response->add_header('Cache-Control', 'no-store');
        $this->render_csv(
            UsageReport::csv(
                (new UsageStore())->rows($from),
                [
                    $this->_('Tag'),
                    $this->_('Methode'),
                    $this->_('Route'),
                    $this->_('Status'),
                    $this->_('Grund'),
                    $this->_('Plattform'),
                    $this->_('Aufrufe'),
                ],
                ['ios' => 'iOS', 'android' => 'Android', 'none' => $this->_('ohne Gerät')]
            ),
            UsageReport::csvFilename($from, $today->format('Y-m-d'))
        );
    }

    /**
     * The anonymous error log: the app requests that likely went wrong,
     * newest first. Correct rejections and core 4xx are not here, only in the
     * statistics. The log is kept for as many days as the statistics. A
     * reference a person reports finds its entry, also an older one.
     */
    public function errors_action()
    {
        $this->retention = UsageRetention::configured();
        $log = new ErrorLog();
        $this->reference = trim(Request::get('reference', ''));
        $this->entries = $log->recent(200, $this->reference);
        $this->stored = $log->count();

        $search = new SearchWidget($this->url_for('manage/errors'));
        $search->addNeedle($this->_('Referenz'), 'reference', true);
        Sidebar::get()->addWidget($search);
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
            time(),
            Runtime::settings()->isFeatureOn('icalKey')
        )) {
            PageLayout::postSuccess(htmlReady(sprintf(
                Runtime::settings()->isFeatureOn('icalKey')
                    ? $this->_('%s ist für die App gesperrt. Verbundene Geräte sind getrennt, ein vorhandener Kalender-Schlüssel ist zurückgesetzt; Stud.IP im Browser bleibt nutzbar.')
                    : $this->_('%s ist für die App gesperrt. Verbundene Geräte sind getrennt; Stud.IP im Browser bleibt nutzbar.'),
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

    /** What the operator has to fix so the app works and reports reach the institution. */
    private function postOperatorNotices(): void
    {
        $settings = Runtime::settings();
        if (!$settings->isConnected()) {
            return;
        }
        if (CoreKeys::currentProblems() !== []) {
            PageLayout::postError(htmlReady(CoreKeys::signInFails()));
        }
        if (!is_string($settings->arrayValue(Settings::INSTANCE)['supportEmail'] ?? null)) {
            PageLayout::postInfo(htmlReady(Help::missingSupportAddress()));
        }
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
