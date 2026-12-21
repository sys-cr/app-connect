<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * The logo of the app is managed from the configuration page; the entry for
 * its address says where to upload a picture instead.
 */
return new class extends Migration
{
    public const DESCRIPTIONS = [
        'APP_CONNECT_LOGO_URL' => 'Adresse des Hochschul-Logos für die App (https://). Das Plugin ruft das Bild ab und liefert es von diesem Server aus; PNG, JPEG oder WebP, höchstens 512 KB. Statt der Adresse eine Datei hochladen: „Logo für die App verwalten“ in der Seitenleiste.',
    ];

    /** What the entry said before. */
    public const FORMER_DESCRIPTIONS = [
        'APP_CONNECT_LOGO_URL' => 'Adresse des Hochschul-Logos für die App, beginnend mit https://. Das Bild wird vom Plugin abgerufen und auf diesem Server ausgeliefert; PNG, JPEG oder WebP, höchstens 512 KB, 32 bis 2048 Pixel je Seite.',
    ];

    public function description()
    {
        return 'Points from the logo address to the upload in the sidebar of the configuration.';
    }

    protected function up()
    {
        $this->describe(self::DESCRIPTIONS);
    }

    protected function down()
    {
        $this->describe(self::FORMER_DESCRIPTIONS);
    }

    /** @param array<string, string> $descriptions */
    private function describe(array $descriptions): void
    {
        $statement = DBManager::get()->prepare('UPDATE `config` SET `description` = ? WHERE `field` = ?');
        foreach ($descriptions as $field => $description) {
            $statement->execute([$description, $field]);
        }
    }
};
