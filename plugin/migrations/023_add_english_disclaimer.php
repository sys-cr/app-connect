<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * The disclaimer becomes bilingual: an English version next to the German
 * one, used on the profile page and announced to the app (#66). The German
 * field's description is refreshed to say it now also reaches the app.
 */
return new class extends Migration
{
    public const FIELDS = [
        'APP_CONNECT_DISCLAIMER_EN' => [
            'type' => 'string',
            'value' => '',
            'description' => 'Englische Fassung des Hinweistextes. Leer: Es wird der deutsche Text verwendet.',
        ],
    ];

    public const DESCRIPTIONS = [
        'APP_CONNECT_DISCLAIMER' => 'Freier Hinweistext (deutsch) auf der Seite „Stud.App Verbindung" und in der App, z. B. dass die Stud.App eine Drittanwendung und kein Angebot der Hochschule ist. Leer: kein Hinweis.',
    ];

    public function description()
    {
        return 'Adds the English disclaimer and notes the German one now reaches the app.';
    }

    protected function up()
    {
        foreach (self::FIELDS as $field => $definition) {
            if (!Config::get()->getMetadata($field)) {
                Config::get()->create($field, $definition + ['range' => 'global', 'section' => 'Stud.App']);
            }
        }
        $statement = DBManager::get()->prepare('UPDATE `config` SET `description` = ? WHERE `field` = ?');
        foreach (self::DESCRIPTIONS as $field => $description) {
            $statement->execute([$description, $field]);
        }
    }

    protected function down()
    {
        foreach (array_keys(self::FIELDS) as $field) {
            Config::get()->delete($field);
        }
    }
};
