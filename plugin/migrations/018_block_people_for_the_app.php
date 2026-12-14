<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

/**
 * The list of people root has blocked for the app and the two event-log
 * actions about it. The log entries name the person and expire like the
 * web-login entries.
 */
return new class extends Migration
{
    /** Action name => [description, info template]. */
    public const ACTIONS = [
        'APPCONNECT_USER_BLOCK' => [
            'Person für die App gesperrt',
            '%user sperrt %user(%affected) für die App.',
        ],
        'APPCONNECT_USER_UNBLOCK' => [
            'Person für die App freigegeben',
            '%user gibt die App für %user(%affected) wieder frei.',
        ],
    ];

    /** 90 days (`log_actions.expires`), like the web-login entries. */
    public const RETENTION_SECONDS = 7776000;

    public function description()
    {
        return 'Adds the block list of app-connect.';
    }

    protected function up()
    {
        DBManager::get()->exec(
            "CREATE TABLE IF NOT EXISTS `app_connect_blocked_users` (
                `user_id` CHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `blocked_by` CHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
                `blocked_at` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        foreach (self::ACTIONS as $name => [$description, $template]) {
            if (!LogAction::findOneByName($name)) {
                StudipLog::registerActionPlugin($name, $description, $template, 'AppConnect');
            }
            $action = LogAction::findOneByName($name);
            if ($action) {
                $action->expires = self::RETENTION_SECONDS;
                $action->store();
            }
        }
    }

    protected function down()
    {
        foreach (array_keys(self::ACTIONS) as $name) {
            StudipLog::unregisterAction($name);
        }
        DBManager::get()->exec('DROP TABLE IF EXISTS `app_connect_blocked_users`');
    }
};
