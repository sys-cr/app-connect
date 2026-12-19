<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * A free disclaimer text shown on the profile page "Stud.App Verbindung", so
 * an operator can state that the Stud.App is a third-party application and not
 * an offering of the university (#62). Empty by default: no notice.
 */
return new class extends Migration
{
    public const FIELDS = [
        'APP_CONNECT_DISCLAIMER' => [
            'type' => 'string',
            'value' => '',
            'description' => 'Freier Hinweistext auf der Seite „Stud.App Verbindung", z. B. dass die Stud.App eine Drittanwendung und kein Angebot der Hochschule ist. Leer: kein Hinweis.',
        ],
    ];

    public function description()
    {
        return 'Adds the free disclaimer text for the profile connection page.';
    }

    protected function up()
    {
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
    }
};
