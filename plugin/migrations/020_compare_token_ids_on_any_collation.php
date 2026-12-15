<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * The plugin's token ids in latin1_bin, like its other id columns. The core
 * creates its OAuth2 tables in the server's default collation, so a site can
 * hold them in utf8mb4_general_ci while the plugin's tables are
 * utf8mb4_unicode_ci; comparing the two in a join fails with error 1267. A
 * latin1 column is converted to the Unicode side and compares on any site.
 */
return new class extends Migration
{
    public function description()
    {
        return 'Stores the token ids of app-connect so that they compare with the core tables on any collation.';
    }

    protected function up()
    {
        $this->convert('CHARACTER SET latin1 COLLATE latin1_bin');
    }

    protected function down()
    {
        $this->convert('CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    private function convert(string $charset): void
    {
        DBManager::get()->exec(
            "ALTER TABLE `app_connect_devices`
                MODIFY `access_token_id` VARCHAR(100) $charset NOT NULL,
                MODIFY `refresh_token_id` VARCHAR(100) $charset NULL"
        );
        DBManager::get()->exec(
            "ALTER TABLE `app_connect_web_login_tickets`
                MODIFY `access_token_id` VARCHAR(100) $charset NULL"
        );
    }
};
