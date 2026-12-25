<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * The switch for the forum in the section "Stud.App", off by default: the
 * apps show nothing of the forum until the operator switches it on.
 */
return new class extends Migration
{
    public const FIELDS = [
        'APP_CONNECT_FEATURE_FORUM' => [
            'type' => 'boolean',
            'value' => 0,
            'description' => 'Zeigt in der App die Foren der Veranstaltungen (ab Stud.IP 6.1). Gibt der Kern ein Forum nicht über die JSON:API frei, führt die App zum Forum im Web. Aus (Vorgabe): Die App zeigt nichts vom Forum an.',
        ],
    ];

    public function description()
    {
        return 'Adds the app-connect switch for the forum.';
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
