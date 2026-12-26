<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * Gives the app client a secret nobody knows. The core's token endpoint then
 * refuses the client by itself, also in a request that runs without the
 * plugin; the plugin's endpoint asks for no secret. Existing connections stay.
 */
return new class extends Migration
{
    public function description()
    {
        return 'Closes the token endpoint of the core to the app client.';
    }

    protected function up()
    {
        $this->storeSecret(password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT));
    }

    /** The version before knows the app client only without a secret. */
    protected function down()
    {
        $this->storeSecret(null);
    }

    private function storeSecret(?string $hash): void
    {
        $db = DBManager::get();
        $stored = $db->fetchColumn(
            "SELECT `value` FROM `app_connect_settings` WHERE `setting_key` = 'oauth_client_id'"
        );
        $clientId = is_string($stored) ? json_decode($stored, true) : null;
        if (!is_scalar($clientId) || (string) $clientId === '') {
            return;
        }
        $db->execute(
            'UPDATE `oauth2_clients` SET `secret` = ?, `chdate` = UNIX_TIMESTAMP() WHERE `id` = ?',
            [$hash, (string) $clientId]
        );
    }
};
