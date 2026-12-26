<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect;

use AppConnect\Devices\DeviceRetention;
use AppConnect\Devices\DeviceService;
use AppConnect\Devices\TokenLedger;
use AppConnect\OAuth2\ClientProvisioner;
use AppConnect\Settings\Settings;

/**
 * Does what the plugin's hooks would have done for a change made while the
 * plugin was not loaded: Stud.IP can run a session of root or a command
 * without plugins. The daily cleanup calls it, so such a change takes effect
 * a day later at most. Without such a change it does nothing.
 */
final class CatchUp
{
    public function __construct(private readonly Settings $settings, private readonly bool $pluginEnabled)
    {
    }

    /** @return int number of connections and accounts it caught up on */
    public function run(): int
    {
        $clientId = $this->settings->clientId();
        if ($clientId === null) {
            return 0;
        }
        $devices = new DeviceService(new TokenLedger(), $clientId);
        return $this->endAccess($devices) + $this->endLockedAccounts($devices) + $this->forgetDeletedAccounts();
    }

    /** Switched off: every connection ends. Plugin disabled: the client is revoked, the connections pause. */
    private function endAccess(DeviceService $devices): int
    {
        if ($this->settings->isEnabled() && $this->pluginEnabled) {
            return 0;
        }
        $provisioner = new ClientProvisioner($this->settings);
        $client = $provisioner->storedClient();
        if ($client !== null && (int) $client->revoked === 0) {
            $provisioner->revoke();
        }
        return $this->settings->isEnabled() ? 0 : $devices->endAll();
    }

    private function endLockedAccounts(DeviceService $devices): int
    {
        $userIds = \DBManager::get()->fetchFirst(
            'SELECT DISTINCT `d`.`user_id` FROM `app_connect_devices` `d`
               JOIN `auth_user_md5` `a` ON `a`.`user_id` = `d`.`user_id`
              WHERE `d`.`revoked_at` IS NULL AND `a`.`locked` = 1'
        );
        foreach ($userIds as $userId) {
            $devices->endEverything((string) $userId);
        }
        return count($userIds);
    }

    private function forgetDeletedAccounts(): int
    {
        $userIds = \DBManager::get()->fetchFirst(
            'SELECT `p`.`user_id` FROM (
                SELECT `user_id` FROM `app_connect_devices`
                UNION SELECT `user_id` FROM `app_connect_pairing_codes`
                UNION SELECT `user_id` FROM `app_connect_blocked_users`) `p`
               LEFT JOIN `auth_user_md5` `a` ON `a`.`user_id` = `p`.`user_id`
              WHERE `a`.`user_id` IS NULL'
        );
        foreach ($userIds as $userId) {
            (new DeviceRetention())->forgetUser((string) $userId);
        }
        return count($userIds);
    }
}
