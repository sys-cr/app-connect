<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * A pairing code remembers which version of the operator's notice the person
 * confirmed when creating it, so the app that redeems the code does not ask
 * again. The value goes with the row, a day after the code expired.
 */
return new class extends Migration
{
    public function description()
    {
        return 'Stores the confirmed version of the notice with a pairing code.';
    }

    protected function up()
    {
        $db = DBManager::get();
        if ($db->fetchAll("SHOW COLUMNS FROM `app_connect_pairing_codes` LIKE 'disclaimer_version'") === []) {
            $db->exec(
                'ALTER TABLE `app_connect_pairing_codes`
                    ADD COLUMN `disclaimer_version` VARCHAR(64) CHARACTER SET latin1 COLLATE latin1_bin NULL DEFAULT NULL AFTER `device_id`'
            );
        }
        SimpleORMap::expireTableScheme();
    }

    protected function down()
    {
        $db = DBManager::get();
        if ($db->fetchAll("SHOW COLUMNS FROM `app_connect_pairing_codes` LIKE 'disclaimer_version'") !== []) {
            $db->exec('ALTER TABLE `app_connect_pairing_codes` DROP COLUMN `disclaimer_version`');
        }
        SimpleORMap::expireTableScheme();
    }
};
