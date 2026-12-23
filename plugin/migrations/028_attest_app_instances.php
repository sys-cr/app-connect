<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * App attestation: the challenges handed out (only their hash), the key a
 * device attested with, attestations of browser sign-ins that register
 * their device later, and the operator's switches in the section
 * "Stud.App".
 */
return new class extends Migration
{
    public const FIELDS = [
        'APP_CONNECT_APP_ATTESTATION' => [
            'type' => 'string',
            'value' => 'off',
            'description' => 'Nachweis der echten Stud.App: off (aus), observe (prüfen und zählen, nichts ablehnen) oder enforce (ohne gültigen Nachweis keine Verbindung). Vor enforce einige Wochen observe und die Statistik ansehen.',
        ],
        'APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY' => [
            'type' => 'boolean',
            'value' => 0,
            'description' => 'Android nur mit Schlüsseln aus der Fernbereitstellung von Google (RKP) zulassen. Lehnt viele ältere Geräte ab; erst einschalten, wenn die Statistik kaum Werksketten zeigt.',
        ],
    ];

    /** The attestation of a device, as columns of the device row and of a pending attestation. */
    private const KEY_COLUMNS = "
        `attest_format` VARCHAR(16) CHARACTER SET latin1 COLLATE latin1_bin NULL,
        `attest_key_id` VARCHAR(64) CHARACTER SET latin1 COLLATE latin1_bin NULL,
        `attest_public_key` VARCHAR(255) CHARACTER SET latin1 COLLATE latin1_bin NULL,
        `attest_counter` INT UNSIGNED NULL,
        `attest_chain` VARCHAR(8) CHARACTER SET latin1 COLLATE latin1_bin NULL,
        `attested_at` INT UNSIGNED NULL";

    public function description()
    {
        return 'Adds app attestation: challenges, device keys and the operator switches.';
    }

    protected function up()
    {
        $db = DBManager::get();
        $db->exec(
            "CREATE TABLE IF NOT EXISTS `app_connect_attestation_challenges` (
                `challenge_hash` CHAR(64) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `expires_at` INT UNSIGNED NOT NULL,
                `used_at` INT UNSIGNED NULL,
                PRIMARY KEY (`challenge_hash`),
                KEY `expires_at` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $db->exec(
            "CREATE TABLE IF NOT EXISTS `app_connect_pending_attestations` (
                `access_token_id` VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                " . trim(self::KEY_COLUMNS) . ",
                `expires_at` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`access_token_id`),
                KEY `expires_at` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $existing = $db->fetchAll("SHOW COLUMNS FROM `app_connect_devices` LIKE 'attest_format'");
        if ($existing === []) {
            $columns = array_map('trim', explode(",\n", trim(self::KEY_COLUMNS)));
            $db->exec('ALTER TABLE `app_connect_devices` ADD COLUMN ' . implode(', ADD COLUMN ', $columns));
        }
        foreach (self::FIELDS as $field => $definition) {
            if (!Config::get()->getMetadata($field)) {
                Config::get()->create($field, $definition + ['range' => 'global', 'section' => 'Stud.App']);
            }
        }
        SimpleORMap::expireTableScheme();
    }

    protected function down()
    {
        foreach (array_keys(self::FIELDS) as $field) {
            Config::get()->delete($field);
        }
        $db = DBManager::get();
        if ($db->fetchAll("SHOW COLUMNS FROM `app_connect_devices` LIKE 'attest_format'") !== []) {
            $db->exec(
                'ALTER TABLE `app_connect_devices` DROP COLUMN `attest_format`, DROP COLUMN `attest_key_id`,
                 DROP COLUMN `attest_public_key`, DROP COLUMN `attest_counter`, DROP COLUMN `attest_chain`,
                 DROP COLUMN `attested_at`'
            );
        }
        $db->exec('DROP TABLE IF EXISTS `app_connect_pending_attestations`');
        $db->exec('DROP TABLE IF EXISTS `app_connect_attestation_challenges`');
        SimpleORMap::expireTableScheme();
    }
};
