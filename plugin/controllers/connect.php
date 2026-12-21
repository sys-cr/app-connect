<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

use AppConnect\Account\AppBlockList;
use AppConnect\Account\PrivilegedAccess;
use AppConnect\Attribution;
use AppConnect\Connect\ConnectLink;
use AppConnect\Connect\Disclaimer;
use AppConnect\Devices\DeviceService;
use AppConnect\Devices\TokenLedger;
use AppConnect\Help;
use AppConnect\Pairing\PairingService;
use AppConnect\Runtime;
use AppConnect\Settings\Settings;

/**
 * Profile → Settings → "Stud.App Verbindung", above "Drittanwendungen":
 * create a pairing code shown as QR code, watch the connection happen, list and
 * remove connected devices. Acts only for the signed-in person; a `username`
 * parameter is ignored. Accounts the operator keeps out of the app (admin and
 * root) cannot connect here, but always end connections they still have.
 *
 * Trails passes the undeclared properties to the view. The core's
 * Trails\Controller does not allow them, so from PHP 8.2 on the attribute
 * is needed here; declaring them instead would hide them from the view.
 */
#[\AllowDynamicProperties]
class ConnectController extends PluginController
{
    private Settings $settings;
    private DeviceService $devices;
    private PairingService $pairing;
    private string $userId;
    /** Whether the person's role may use the app; else only existing connections can be ended. */
    private bool $mayConnect;

    public function before_filter(&$action, &$args)
    {
        parent::before_filter($action, $args);
        $this->response->add_header('X-Frame-Options', 'DENY');
        $this->response->add_header('Content-Security-Policy', "frame-ancestors 'none'");
        $GLOBALS['perm']->check('autor');
        $this->settings = Runtime::settings();
        if (!$this->settings->isConnected() || !$this->settings->isProfileEntryEnabled()) {
            throw new AccessDeniedException($this->_('Die Verbindung mit der App ist an dieser Hochschule nicht eingeschaltet.'));
        }
        $this->userId = (string) User::findCurrent()?->id;
        $this->devices = new DeviceService(new TokenLedger(), (string) $this->settings->clientId());
        // admin and root may connect only when the operator allows privileged
        // accounts (APP_CONNECT_WEB_LOGIN_PRIVILEGED). Second layer behind the
        // hidden navigation entry: it also stops a direct URL.
        $this->mayConnect = PrivilegedAccess::allows(User::findCurrent());
        if (!$this->mayConnect && !$this->devices->hasConnections($this->userId)) {
            throw new AccessDeniedException($this->_('Konten mit den Rollen Admin oder Root können die App an dieser Hochschule nicht verbinden.'));
        }
        $this->pairing = new PairingService();
        if (Navigation::hasItem(AppConnect::NAVIGATION_PATH)) {
            Navigation::activateItem(AppConnect::NAVIGATION_PATH);
        }
        PageLayout::setTitle($this->_('Stud.App Verbindung'));
        Help::addToHelpbar(Help::CONNECT, $this->settings->isPairingEnabled());
        Attribution::addToHelpbar();
    }

    public function index_action()
    {
        $this->plugin->addPageScript('connect.js');
        $this->blocked = AppBlockList::isBlocked($this->userId);
        $this->role_refused = !$this->mayConnect;
        $this->pairing_enabled = $this->settings->isPairingEnabled() && !$this->blocked && $this->mayConnect;
        $this->device_list = $this->devices->activeDevices($this->userId);
        $this->unassigned_count = count($this->devices->unassignedTokens($this->userId));
        $this->status_url = $this->url_for('connect/status');
        $this->index_url = $this->url_for('connect/index');
        $this->new_code = $this->new_code ?? null;
        $disclaimer = $this->disclaimer();
        $this->disclaimer_text = $disclaimer?->text((string) ($_SESSION['_language'] ?? ''));
        $this->disclaimer_version = $disclaimer?->version();
    }

    public function create_code_action()
    {
        CSRFProtection::verifyUnsafeRequest();
        if (!$this->settings->isPairingEnabled() || !$this->mayConnect || AppBlockList::isBlocked($this->userId)) {
            $this->redirect('connect/index');
            return;
        }
        // Creating the code confirms the notice next to the button, but only
        // the version the person has seen: after a change the app asks.
        $current = $this->disclaimer()?->version();
        $created = $this->pairing->create(
            $this->userId,
            $current !== null && Request::get('disclaimer_version') === $current ? $current : null
        );
        if ($created === null) {
            PageLayout::postError($this->_('Sie haben in der letzten Stunde zu viele Codes erzeugt. Bitte versuchen Sie es später noch einmal.'));
            $this->redirect('connect/index');
            return;
        }
        // The code exists only in this response; the database keeps its hash.
        $this->new_code = [
            'landing_url' => ConnectLink::landingUrl(Runtime::baseUrl(), $created['code']),
            'expires_in' => max(0, $created['expires_at'] - time()),
        ];
        $this->response->add_header('Cache-Control', 'no-store');
        $this->index_action();
        $this->render_action('index');
    }

    public function discard_code_action()
    {
        CSRFProtection::verifyUnsafeRequest();
        $this->pairing->discard($this->userId);
        $this->redirect('connect/index');
    }

    public function status_action()
    {
        $status = $this->pairing->status($this->userId);
        $data = ['state' => $status['state']];
        if (isset($status['expires_at'])) {
            $data['expires_in'] = max(0, $status['expires_at'] - time());
        }
        if (isset($status['device'])) {
            $data['device'] = [
                'name' => (string) $status['device']->name,
                'platform' => $status['device']->platform === 'ios' ? 'iOS' : 'Android',
                'time' => date('H:i', (int) $status['device']->paired_at),
            ];
        }
        $this->response->add_header('Cache-Control', 'no-store');
        $this->render_json($data);
    }

    public function remove_action($id = null)
    {
        CSRFProtection::verifyUnsafeRequest();
        if ($this->devices->remove($this->userId, (int) $id)) {
            PageLayout::postSuccess($this->_('Das Gerät wurde entfernt. Die App darauf kann nicht mehr auf Ihr Konto zugreifen. Ein Kalender-Abo endet erst, wenn Sie den Kalender-Schlüssel zurücksetzen.'));
        }
        $this->redirect('connect/index');
    }

    public function end_unassigned_action()
    {
        CSRFProtection::verifyUnsafeRequest();
        $count = $this->devices->endUnassigned($this->userId);
        if ($count > 0) {
            PageLayout::postSuccess($this->_('Die weiteren Anmeldungen wurden beendet.'));
        }
        $this->redirect('connect/index');
    }

    /** The operator's notice; null when none is configured. */
    private function disclaimer(): ?Disclaimer
    {
        return Disclaimer::from($this->settings->arrayValue(Settings::INSTANCE));
    }
}
