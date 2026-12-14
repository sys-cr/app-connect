<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * Anonymous statistics of the app's requests: the table of the daily counts
 * and the retention entry in the section "Stud.App". The counts name no
 * person, no device and no token.
 */
return new class extends Migration
{
    public const FIELDS = [
        'APP_CONNECT_STATISTICS_RETENTION_DAYS' => [
            'type' => 'integer',
            'value' => 90,
            'description' => 'Tage, die die Statistik der App-Aufrufe aufbewahrt wird (Admin → System → Stud.App). 0 schaltet die Zählung aus und löscht beim nächsten Aufräumen, was gezählt wurde. Höchstens 3650.',
        ],
    ];

    public function description()
    {
        return 'Adds the anonymous request statistics of app-connect.';
    }

    protected function up()
    {
        DBManager::get()->exec(
            "CREATE TABLE IF NOT EXISTS `app_connect_usage` (
                `day` DATE NOT NULL,
                `method` VARCHAR(7) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `route` VARCHAR(191) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `status` SMALLINT UNSIGNED NOT NULL,
                `platform` VARCHAR(7) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `calls` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`day`, `method`, `route`, `status`, `platform`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        foreach (self::FIELDS as $field => $definition) {
            if (!Config::get()->getMetadata($field)) {
                Config::get()->create($field, $definition + ['range' => 'global', 'section' => 'Stud.App']);
            }
        }
    }

    protected function down()
    {
        foreach (array_keys(self::FIELDS) as $field) {
            Config::get()->delete($field);
        }
        DBManager::get()->exec('DROP TABLE IF EXISTS `app_connect_usage`');
    }
};
