<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * The refresh tokens a device used up, to recognise one that comes back,
 * and the operator's maximum age of an app connection in the section
 * "Stud.App".
 */
return new class extends Migration
{
    public const FIELDS = [
        'APP_CONNECT_MAX_CONNECTION_DAYS' => [
            'type' => 'integer',
            'value' => 0,
            'description' => 'Höchstdauer einer App-Verbindung in Tagen, gerechnet ab dem Verbinden. Danach muss die App neu verbunden werden. 0: keine Höchstdauer. Höchstens 3650.',
        ],
    ];

    public function description()
    {
        return 'Recognises used-up refresh tokens and adds a maximum age of app connections.';
    }

    protected function up()
    {
        DBManager::get()->exec(
            "CREATE TABLE IF NOT EXISTS `app_connect_replaced_tokens` (
                `refresh_token_id` VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `device_row_id` BIGINT UNSIGNED NOT NULL,
                `replaced_at` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`refresh_token_id`),
                KEY `device_row_id` (`device_row_id`),
                KEY `replaced_at` (`replaced_at`)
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
        DBManager::get()->exec('DROP TABLE IF EXISTS `app_connect_replaced_tokens`');
    }
};
