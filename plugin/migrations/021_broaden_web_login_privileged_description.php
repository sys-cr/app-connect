<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * APP_CONNECT_WEB_LOGIN_PRIVILEGED now gates the whole app connection for
 * admin and root, not only the web login: off hides the profile entry and
 * refuses pairing as well (#60). This brings the stored description up to
 * date; Config::create() in migration 016 wrote the old one only once.
 */
return new class extends Migration
{
    public const DESCRIPTIONS = [
        'APP_CONNECT_WEB_LOGIN_PRIVILEGED' => 'Erlaubt Konten mit den Rollen admin und root, die App zu verbinden und sich aus der App im Web anzumelden. Aus (Vorgabe): kein Eintrag „Stud.App Verbindung“ im Profil, keine Kopplung, kein Web-Login aus der App; Anmeldung im Browser wie gewohnt.',
    ];

    public function description()
    {
        return 'Broadens the description of APP_CONNECT_WEB_LOGIN_PRIVILEGED to cover pairing.';
    }

    protected function up()
    {
        $statement = DBManager::get()->prepare('UPDATE `config` SET `description` = ? WHERE `field` = ?');
        foreach (self::DESCRIPTIONS as $field => $description) {
            $statement->execute([$description, $field]);
        }
    }

    protected function down()
    {
        DBManager::get()
            ->prepare('UPDATE `config` SET `description` = ? WHERE `field` = ?')
            ->execute([
                'Erlaubt die Anmeldung im Web aus der App auch für Konten mit den Rollen admin und root. Aus (Vorgabe): Diese Konten melden sich im Browser wie gewohnt an.',
                'APP_CONNECT_WEB_LOGIN_PRIVILEGED',
            ]);
    }
};
