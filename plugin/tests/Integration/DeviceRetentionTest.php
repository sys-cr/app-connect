<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Integration;

use AppConnect\Devices\DeviceRetention;

/**
 * The purge joins the plugin's device rows to the core's OAuth2 tables. The
 * core creates those in the server's default collation, which differs from
 * site to site.
 */
final class DeviceRetentionTest extends IntegrationTestCase
{
    private const USER = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    /** @return array<string, array{string}> */
    public static function coreCollations(): array
    {
        return [
            'utf8mb4_general_ci' => ['CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'],
            'utf8mb4_unicode_ci' => ['CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'],
            'utf8mb3_general_ci' => ['CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci'],
            'latin1_swedish_ci' => ['CHARSET=latin1 COLLATE=latin1_swedish_ci'],
        ];
    }

    /** @dataProvider coreCollations */
    public function testPurgeWorksWhateverCollationTheCoreTablesHave(string $collation): void
    {
        $this->recreateCoreTables($collation);
        $now = time();
        $longAgo = $now - DeviceRetention::GRACE_SECONDS - 60;
        $this->device('kept', 'r-kept', refreshExpiresAt: $now + 86400);
        $this->device('ended', 'r-ended', refreshExpiresAt: $longAgo);
        $this->device('browser', null, accessExpiresAt: $longAgo);

        self::assertSame(2, (new DeviceRetention())->purge($now));
        self::assertSame(
            ['kept'],
            \DBManager::get()->fetchFirst('SELECT `access_token_id` FROM `app_connect_devices`')
        );
    }

    /** The columns before this fix, against a site whose core tables are general_ci. */
    public function testWithoutTheFixTheJoinFailsOnMixedCollations(): void
    {
        $migration = require __DIR__ . '/../../migrations/020_compare_token_ids_on_any_collation.php';
        (new \ReflectionMethod($migration, 'down'))->invoke($migration);
        $this->recreateCoreTables('CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');
        $this->device('ended', 'r-ended', refreshExpiresAt: time() - DeviceRetention::GRACE_SECONDS - 60);

        $this->expectExceptionMessage('1267');
        (new DeviceRetention())->purge(time());
    }

    private function recreateCoreTables(string $collation): void
    {
        $db = \DBManager::get();
        $db->exec('DROP TABLE IF EXISTS `oauth2_refresh_tokens`');
        $db->exec('DROP TABLE IF EXISTS `oauth2_access_tokens`');
        $db->exec("CREATE TABLE `oauth2_access_tokens` (
            `id` VARCHAR(100) NOT NULL PRIMARY KEY, `user_id` CHAR(32) NULL, `client_id` INT NOT NULL,
            `revoked` TINYINT(1) NOT NULL DEFAULT 0, `expires_at` INT NULL) ENGINE=InnoDB DEFAULT $collation");
        $db->exec("CREATE TABLE `oauth2_refresh_tokens` (
            `id` VARCHAR(100) NOT NULL PRIMARY KEY, `access_token_id` VARCHAR(100) NOT NULL,
            `revoked` TINYINT(1) NOT NULL DEFAULT 0, `expires_at` INT NULL) ENGINE=InnoDB DEFAULT $collation");
    }

    private function device(
        string $accessId,
        ?string $refreshId,
        ?int $accessExpiresAt = null,
        ?int $refreshExpiresAt = null,
    ): void {
        $db = \DBManager::get();
        $db->execute(
            'INSERT INTO `oauth2_access_tokens` (`id`, `user_id`, `client_id`, `expires_at`) VALUES (?, ?, 7, ?)',
            [$accessId, self::USER, $accessExpiresAt ?? time() - 10]
        );
        if ($refreshId !== null) {
            $db->execute(
                'INSERT INTO `oauth2_refresh_tokens` (`id`, `access_token_id`, `expires_at`) VALUES (?, ?, ?)',
                [$refreshId, $accessId, $refreshExpiresAt]
            );
        }
        $db->execute(
            "INSERT INTO `app_connect_devices` (`device_id`, `user_id`, `name`, `platform`, `paired_via`,
                `access_token_id`, `refresh_token_id`, `bound_at`, `paired_at`, `mkdate`, `chdate`)
             VALUES (UUID(), ?, 'Phone', 'ios', 'pairing', ?, ?, 1, 1, 1, 1)",
            [self::USER, $accessId, $refreshId]
        );
    }
}
