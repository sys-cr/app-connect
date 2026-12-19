<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * Breaks the request statistics down by the reason of the answer and adds the
 * anonymous error log. The daily counts gain a `reason` column (the plugin
 * error code of the answer, "" for calls below 400 and for the core's routes),
 * so the statistics tell a correct rejection from a real problem. The new
 * table `app_connect_errors` keeps one row per request that likely went wrong,
 * with no person, device or token. Both are kept for the number of days the
 * statistics retention sets (APP_CONNECT_STATISTICS_RETENTION_DAYS).
 */
return new class extends Migration
{
    public function description()
    {
        return 'Adds the reason breakdown and the anonymous error log of app-connect.';
    }

    protected function up()
    {
        $db = DBManager::get();
        if (!$this->hasReasonColumn($db)) {
            $db->exec(
                "ALTER TABLE `app_connect_usage`
                    ADD COLUMN `reason` VARCHAR(64) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '' AFTER `status`,
                    DROP PRIMARY KEY,
                    ADD PRIMARY KEY (`day`, `method`, `route`, `status`, `reason`, `platform`)"
            );
        }
        $db->exec(
            "CREATE TABLE IF NOT EXISTS `app_connect_errors` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `at` INT UNSIGNED NOT NULL,
                `method` VARCHAR(7) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `route` VARCHAR(191) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `status` SMALLINT UNSIGNED NOT NULL,
                `reason` VARCHAR(64) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
                `platform` VARCHAR(7) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
                `app_version` VARCHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
                `core_version` VARCHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
                `plugin_version` VARCHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
                `title` VARCHAR(191) NOT NULL DEFAULT '',
                `reference` VARCHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
                PRIMARY KEY (`id`),
                KEY `at` (`at`),
                KEY `reference` (`reference`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    protected function down()
    {
        $db = DBManager::get();
        $db->exec('DROP TABLE IF EXISTS `app_connect_errors`');
        if ($this->hasReasonColumn($db)) {
            // Collapse rows that differ only by reason, so the smaller key fits.
            $db->exec(
                'CREATE TEMPORARY TABLE `app_connect_usage_rollup` AS
                    SELECT `day`, `method`, `route`, `status`, `platform`, SUM(`calls`) AS `calls`
                      FROM `app_connect_usage`
                     GROUP BY `day`, `method`, `route`, `status`, `platform`'
            );
            $db->exec('DELETE FROM `app_connect_usage`');
            $db->exec(
                "ALTER TABLE `app_connect_usage`
                    DROP PRIMARY KEY,
                    DROP COLUMN `reason`,
                    ADD PRIMARY KEY (`day`, `method`, `route`, `status`, `platform`)"
            );
            $db->exec(
                'INSERT INTO `app_connect_usage` (`day`, `method`, `route`, `status`, `platform`, `calls`)
                    SELECT `day`, `method`, `route`, `status`, `platform`, `calls` FROM `app_connect_usage_rollup`'
            );
            $db->exec('DROP TEMPORARY TABLE `app_connect_usage_rollup`');
        }
    }

    private function hasReasonColumn($db): bool
    {
        return $db->fetchAll("SHOW COLUMNS FROM `app_connect_usage` LIKE 'reason'") !== [];
    }
};
