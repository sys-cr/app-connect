<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

/*
 * Test helper inside the Stud.IP container of the end-to-end tests. It
 * bootstraps Stud.IP and loads the plugin, so a change of a configuration
 * entry runs the plugin's hook exactly as in Admin -> System -> Konfiguration.
 * Prints JSON. Never point it at a production installation.
 *
 *   setup                     test accounts, pairing on, app connection on
 *   state                     whether the app connection is on, the client id
 *   config FIELD VALUE        stores a configuration entry (true/false for switches)
 *   enable-at URL             switches on with ABSOLUTE_URI_STUDIP = URL
 *   code USERNAME             a pairing code for the account, stored as its hash
 *   lock USERNAME 1|0         locks or unlocks the account
 *   devices USERNAME          the device rows of the account
 *   end-devices USERNAME      ends every connection of the account
 *   clear-errors              empties the error log
 *   log-errors N              N entries of the same error in the error log
 *   reset-limits              clears what the rate limits count: counters, pairing codes and web login tickets
 *   export USERNAME           the plugin's part of the data export of the account
 *   mails TO                  the subjects of the mails to TO in the debug mail log
 *   course USERNAME           a course of the account in its calendar: two dates of a
 *                             weekly cycle, one single date and one cancelled date
 */

declare(strict_types=1);

use AppConnect\Connect\PairingCode;
use AppConnect\Runtime;
use AppConnect\Settings\OperatorConfig;

require '/var/www/studip/cli/studip_cli_env.inc.php';
require_once '/var/www/studip/composer/autoload.php';
require_once '/var/www/studip/public/plugins_packages/studapp/AppConnect/bootstrap.php';

/** username => [perms, first name, last name] */
const E2E_USERS = [
    'e2e_autor' => ['autor', 'Anna', 'Autorin'],
    'e2e_locked' => ['autor', 'Lars', 'Gesperrt'],
    'e2e_web' => ['autor', 'Wiebke', 'Weblogin'],
    'e2e_password' => ['autor', 'Paul', 'Passwort'],
    'e2e_blocked' => ['autor', 'Berta', 'Gesperrt'],
    'e2e_secure' => ['autor', 'Sina', 'Sicher'],
];

/** The hash of the password "testing", as for root@studip in db/studip-root-user.sql. */
const E2E_PASSWORD_HASH = '$2a$08$E2oDjsPcmCrnJT3GiSvHGugLhyUc1mlpcB3FstDzgMwgnIdzi8iSW';

function out(mixed $value): void
{
    echo json_encode($value, JSON_UNESCAPED_SLASHES), "\n";
}

function user(string $username): User
{
    return User::findByUsername($username) ?? throw new RuntimeException("No account $username");
}

/** The plugin hooks into ConfigValueDidChange in its constructor. */
function loadPlugin(): void
{
    $plugin = PluginEngine::getPlugin('AppConnect');
    if ($plugin === null) {
        throw new RuntimeException('The plugin is not active');
    }
}

function store(string $field, mixed $value): void
{
    loadPlugin();
    Config::get()->store($field, $value);
}

function state(): array
{
    $settings = Runtime::settings();
    return ['enabled' => $settings->isEnabled(), 'clientId' => $settings->clientId()];
}

function switchValue(string $value): bool|string
{
    return match ($value) {
        'true' => true,
        'false' => false,
        default => $value,
    };
}

$args = array_slice($argv, 1);
switch ($args[0] ?? '') {
    case 'setup':
        foreach (E2E_USERS as $username => [$perms, $first, $last]) {
            $account = User::findByUsername($username) ?? User::build([
                'username' => $username,
                'perms' => $perms,
                'Vorname' => $first,
                'Nachname' => $last,
                'Email' => $username . '@example.org',
                'auth_plugin' => 'standard',
                'visible' => 'yes',
            ]);
            $account->password = E2E_PASSWORD_HASH;
            $account->store();
            UserConfig::get($account->id)->store('TERMS_ACCEPTED', 1);
        }
        // root opens plugin pages in the tests as well.
        $root = user('root@studip');
        $root->visible = 'yes';
        $root->store();
        UserConfig::get($root->id)->store('TERMS_ACCEPTED', 1);
        store(OperatorConfig::PAIRING_ENABLED, true);
        if (!Runtime::settings()->isEnabled()) {
            store(OperatorConfig::ENABLED, true);
        }
        out(state());
        break;
    case 'state':
        out(state());
        break;
    case 'config':
        store((string) $args[1], switchValue((string) ($args[2] ?? '')));
        out(state());
        break;
    case 'enable-at':
        $GLOBALS['ABSOLUTE_URI_STUDIP'] = (string) $args[1];
        store(OperatorConfig::ENABLED, true);
        out(state());
        break;
    case 'code':
        $code = PairingCode::generate();
        DBManager::get()->execute(
            'INSERT INTO `app_connect_pairing_codes` (`code_hash`, `user_id`, `expires_at`, `mkdate`) VALUES (?, ?, ?, ?)',
            [PairingCode::hash($code), user((string) $args[1])->id, time() + 300, time()]
        );
        out(['code' => $code]);
        break;
    case 'lock':
        // The plugin reacts to the changed account, as in a web request.
        loadPlugin();
        $account = user((string) $args[1]);
        $account->locked = (int) ($args[2] ?? 1);
        $account->store();
        out(['locked' => (bool) $account->locked]);
        break;
    case 'client-as-before':
        // The app client as versions up to 1.3.0 created it: without a secret.
        $app = \Studip\OAuth2\Models\Client::find((string) Runtime::settings()->clientId());
        $app->secret = null;
        $app->store();
        out(['confidential' => $app->confidential()]);
        break;
    case 'migrate-client':
        loadPlugin();
        $migration = require dirname((new ReflectionClass('AppConnect'))->getFileName()) . '/migrations/030_give_client_unknown_secret.php';
        $migration->migrate('up');
        $app = \Studip\OAuth2\Models\Client::find((string) Runtime::settings()->clientId());
        out(['confidential' => $app->confidential()]);
        break;
    case 'foreign-client':
        // A second OAuth2 client of the core, as another app would register it.
        $foreign = \Studip\OAuth2\Models\Client::findOneBySQL('`name` = ?', ['E2E Fremde App'])
            ?? \Studip\OAuth2\Models\Client::createClient(
                'E2E Fremde App',
                'https://client.example.org/callback',
                false,
                'E2E',
                'https://client.example.org',
                null,
                null
            );
        out(['clientId' => (string) $foreign->id, 'redirectUri' => 'https://client.example.org/callback']);
        break;
    case 'ical-key':
        out(['key' => (string) UserConfig::get(user((string) $args[1])->id)->getValue('ICAL_EXPORT_KEY')]);
        break;
    case 'set-password':
        // As the settings page stores a new password: through the account
        // object, with the plugin loaded as in every web request.
        PluginEngine::getPlugin('AppConnect');
        $account = user((string) $args[1]);
        $account->password = UserManagement::getPwdHasher()->HashPassword((string) $args[2]);
        $account->store();
        out(['ok' => true]);
        break;
    case 'age-device':
        DBManager::get()->execute(
            'UPDATE `app_connect_devices` SET `paired_at` = `paired_at` - ? WHERE `user_id` = ? AND `revoked_at` IS NULL',
            [(int) $args[2], user((string) $args[1])->id]
        );
        out(['ok' => true]);
        break;
    case 'age-replaced':
        DBManager::get()->execute(
            'UPDATE `app_connect_replaced_tokens` SET `replaced_at` = `replaced_at` - ?',
            [(int) $args[1]]
        );
        out(['ok' => true]);
        break;
    case 'migrate-all':
        // Every migration of the plugin down or up, as uninstalling and installing run them.
        $down = $args[1] === 'down';
        $files = glob(dirname((new ReflectionClass(Runtime::class))->getFileName(), 3) . '/migrations/*.php');
        $down ? rsort($files) : sort($files);
        foreach ($files as $file) {
            (require $file)->migrate($down ? 'down' : 'up');
        }
        out(['migrations' => count($files)]);
        break;
    case 'schema':
        $db = DBManager::get();
        $tables = [];
        foreach ($db->fetchFirst("SHOW TABLES LIKE 'app\\_connect\\_%'") as $table) {
            $create = $db->fetchOne("SHOW CREATE TABLE `$table`")['Create Table'];
            $tables[$table] = preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
        }
        out([
            'tables' => $tables,
            'config' => $db->fetchAll("SELECT `field`, `type`, `value`, `description` FROM `config` WHERE `field` LIKE 'APP\\_CONNECT\\_%' ORDER BY `field`"),
        ]);
        break;
    case 'without-hooks':
        // A change by root in a session without plugins: the core's row alone.
        [$sql, $values] = match ((string) $args[1]) {
            'lock' => ['UPDATE `auth_user_md5` SET `locked` = 1 WHERE `user_id` = ?', [user((string) $args[2])->id]],
            'switch' => [
                'UPDATE `config_values` SET `value` = ? WHERE `field` = ? AND `range_id` = "studip"',
                [(string) $args[2], OperatorConfig::ENABLED],
            ],
        };
        out(['rows' => DBManager::get()->execute($sql, $values)]);
        break;
    case 'cleanup':
        require_once dirname((new ReflectionClass(Runtime::class))->getFileName(), 3) . '/cronjobs/AppConnectCleanupJob.php';
        out(['result' => (new AppConnectCleanupJob())->execute(null)]);
        break;
    case 'open-challenges':
        out(['count' => (int) DBManager::get()->fetchColumn(
            'SELECT COUNT(*) FROM `app_connect_attestation_challenges` WHERE `used_at` IS NULL'
        )]);
        break;
    case 'fill-counter':
        // The counters whose name starts with the given one stand at the given number; 0 deletes them.
        DBManager::get()->execute(
            (int) $args[2] === 0
                ? 'DELETE FROM `app_connect_counters` WHERE `counter_key` LIKE CONCAT(?, "%") AND 0 = ?'
                : 'UPDATE `app_connect_counters` SET `count` = ? WHERE `counter_key` LIKE CONCAT(?, "%")',
            (int) $args[2] === 0 ? ['app-connect/' . $args[1], 0] : [(int) $args[2], 'app-connect/' . $args[1]]
        );
        out(['ok' => true]);
        break;
    case 'hide-settings':
        DBManager::get()->exec(($args[1] ?? '1') === '1'
            ? 'RENAME TABLE `app_connect_settings` TO `app_connect_settings_hidden`'
            : 'RENAME TABLE `app_connect_settings_hidden` TO `app_connect_settings`');
        out(['ok' => true]);
        break;
    case 'end-tokens':
        // The refresh tokens of the person's devices are revoked, the devices stay,
        // as after a refresh at the core endpoint under a version before 1.3.
        DBManager::get()->execute(
            'UPDATE `oauth2_refresh_tokens` `r` JOIN `app_connect_devices` `d` ON `d`.`refresh_token_id` = `r`.`id`
                SET `r`.`revoked` = 1 WHERE `d`.`user_id` = ? AND `d`.`revoked_at` IS NULL',
            [user((string) $args[1])->id]
        );
        out(['ok' => true]);
        break;
    case 'devices':
        out(DBManager::get()->fetchAll(
            'SELECT `id`, `device_id`, `paired_via`, `access_token_id`, `refresh_token_id`, `revoked_at`, `attest_format`
               FROM `app_connect_devices` WHERE `user_id` = ? ORDER BY `id`',
            [user((string) $args[1])->id]
        ));
        break;
    case 'export':
        $storage = new StoredUserData(user((string) $args[1])->id);
        AppConnect\Privacy\UserDataExport::export($storage);
        out(array_map(
            static fn (array $table): array => ['key' => $table['key'], 'rows' => $table['value']],
            $storage->getTabularData()
        ));
        break;
    case 'mails':
        // The debug transport writes each mail as a block that starts with "-- <time>".
        $log = rtrim((string) $GLOBALS['TMP_PATH'], '/') . '/' . ($GLOBALS['DEBUG_MAIL_LOG_FILE_NAME'] ?? 'studip-mail-debug.log');
        $subjects = [];
        foreach (preg_split('/^-- /m', is_readable($log) ? (string) file_get_contents($log) : '') ?: [] as $block) {
            // 6.0 writes "To:  <address>" and an encoded subject, 6.3 both plain.
            if (preg_match('/^To:\s*<?' . preg_quote((string) $args[1], '/') . '>?\s*$/m', $block) === 1
                && preg_match('/^Subject: (.*)$/m', $block, $match) === 1) {
                $subject = trim($match[1]);
                $subjects[] = str_contains($subject, '=?')
                    ? (string) iconv_mime_decode($subject, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')
                    : $subject;
            }
        }
        out($subjects);
        break;
    case 'course':
        $account = user((string) $args[1]);
        $course = Course::build([
            'name' => 'E2E Kurs ' . bin2hex(random_bytes(3)),
            'status' => 1,
            'Institut_id' => (string) Institute::findOneBySQL('1 ORDER BY `Name`')?->id,
            'start_time' => (int) (Semester::findCurrent()?->beginn ?? time()),
            'visible' => 1,
        ]);
        $course->store();
        CourseMember::build([
            'seminar_id' => $course->id, 'user_id' => $account->id, 'status' => 'autor',
            'gruppe' => 3, 'bind_calendar' => 1, 'visible' => 'yes',
        ])->store();
        $tomorrow = strtotime('tomorrow 10:00');
        $cycle = SeminarCycleDate::build([
            'seminar_id' => $course->id, 'start_time' => '10:00:00', 'end_time' => '12:00:00',
            'weekday' => (int) date('w', $tomorrow), 'description' => '', 'sws' => 2, 'cycle' => 0,
            'week_offset' => 0, 'end_offset' => null,
        ]);
        $cycle->store();
        // Some versions create the dates of a new cycle themselves; the test
        // wants exactly the dates below.
        CourseDate::deleteBySQL('`range_id` = ?', [$course->id]);
        CourseExDate::deleteBySQL('`range_id` = ?', [$course->id]);
        $dates = [];
        foreach ([[0, $cycle->id], [7, $cycle->id], [3, null]] as [$days, $metadate]) {
            $date = CourseDate::build([
                'range_id' => $course->id, 'autor_id' => $account->id, 'date' => $tomorrow + $days * 86400,
                'end_time' => $tomorrow + $days * 86400 + 7200, 'date_typ' => 1, 'metadate_id' => $metadate,
            ]);
            $date->store();
            $dates[] = $date->id;
        }
        CourseExDate::build([
            'range_id' => $course->id, 'autor_id' => $account->id, 'date' => $tomorrow + 10 * 86400,
            'end_time' => $tomorrow + 10 * 86400 + 7200, 'date_typ' => 1, 'metadate_id' => $cycle->id,
            'content' => 'Ausfall',
        ])->store();
        out(['course' => $course->id, 'name' => (string) $course->getFullName(), 'cycle' => (string) $cycle->toString(), 'first' => $tomorrow]);
        break;
    case 'user-id':
        out(['id' => user((string) $args[1])->id]);
        break;
    case 'usage':
        // The counts of the app's requests of today, by the plugin's own date (Stud.IP's time
        // zone), which differs from the database's CURDATE() around midnight.
        out(['routes' => DBManager::get()->fetchAll(
            'SELECT `method`, `route`, `status`, `platform`, `calls` FROM `app_connect_usage` WHERE `day` = ? ORDER BY `route`, `method`, `status`',
            [date('Y-m-d')]
        )]);
        break;
    case 'breakdown':
        // The counts of today broken down by reason.
        out(['rows' => DBManager::get()->fetchAll(
            'SELECT `method`, `route`, `status`, `reason`, `platform`, `calls` FROM `app_connect_usage`
              WHERE `day` = ? ORDER BY `route`, `method`, `status`, `reason`',
            [date('Y-m-d')]
        )]);
        break;
    case 'errors':
        // The anonymous error log, newest first.
        out(['errors' => DBManager::get()->fetchAll(
            'SELECT `at`, `method`, `route`, `status`, `reason`, `platform`, `app_version`,
                    `core_version`, `plugin_version`, `title`, `reference`
               FROM `app_connect_errors` ORDER BY `at` DESC, `id` DESC'
        )]);
        break;
    case 'block':
        // Only the entry, without ending the tokens: what a token issued after the block meets.
        DBManager::get()->execute(
            'REPLACE INTO `app_connect_blocked_users` (`user_id`, `blocked_by`, `blocked_at`) VALUES (?, ?, ?)',
            [user((string) $args[1])->id, '', time()]
        );
        out(['blocked' => true]);
        break;
    case 'unblock':
        DBManager::get()->execute('DELETE FROM `app_connect_blocked_users` WHERE `user_id` = ?', [user((string) $args[1])->id]);
        out(['blocked' => false]);
        break;
    case 'end-devices':
        $id = user((string) $args[1])->id;
        $devices = new AppConnect\Devices\DeviceService(new AppConnect\Devices\TokenLedger(), (string) Runtime::settings()->clientId());
        foreach ($devices->activeDevices($id) as $row) {
            $devices->remove($id, (int) $row->id);
        }
        $devices->endUnassigned($id);
        out(['ok' => true]);
        break;
    case 'log-errors':
        for ($i = 0; $i < (int) $args[1]; $i++) {
            (new AppConnect\Usage\ErrorLog())->record(time(), 'GET', '/v1/e2e', 400, 'app-connect-invalid-timestamp', '', '', '', '', '', 'e2e');
        }
        out(['ok' => true]);
        break;
    case 'clear-errors':
        DBManager::get()->exec('DELETE FROM `app_connect_errors`');
        out(['ok' => true]);
        break;
    case 'reset-limits':
        DBManager::get()->exec('DELETE FROM `app_connect_counters`');
        DBManager::get()->exec('DELETE FROM `app_connect_pairing_codes`');
        DBManager::get()->exec('DELETE FROM `app_connect_web_login_tickets`');
        out(['ok' => true]);
        break;
    default:
        fwrite(STDERR, "Unknown command\n");
        exit(2);
}
