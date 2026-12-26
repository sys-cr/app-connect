<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/** Corrects a quotation mark in the description of the German disclaimer. */
return new class extends Migration
{
    public const DESCRIPTIONS = [
        'APP_CONNECT_DISCLAIMER' => 'Freier Hinweistext (deutsch) auf der Seite „Stud.App Verbindung“ und in der App, z. B. dass die Stud.App eine Drittanwendung und kein Angebot der Hochschule ist. Leer: kein Hinweis.',
    ];

    public function description()
    {
        return 'Corrects a quotation mark in a description.';
    }

    protected function up()
    {
        $statement = DBManager::get()->prepare('UPDATE `config` SET `description` = ? WHERE `field` = ?');
        foreach (self::DESCRIPTIONS as $field => $description) {
            $statement->execute([$description, $field]);
        }
    }
};
