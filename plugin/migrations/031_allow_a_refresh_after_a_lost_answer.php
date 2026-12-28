<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * Whether the tokens issued for a used-up refresh token were ever used.
 * Until then a repeat of the used-up token is the app that never got the
 * answer. Rows from before count as used.
 */
return new class extends Migration
{
    public function description()
    {
        return 'Lets the app refresh again after a lost answer.';
    }

    protected function up()
    {
        DBManager::get()->exec(
            'ALTER TABLE `app_connect_replaced_tokens`
               ADD `successor_used` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1'
        );
    }

    protected function down()
    {
        DBManager::get()->exec('ALTER TABLE `app_connect_replaced_tokens` DROP `successor_used`');
    }
};
