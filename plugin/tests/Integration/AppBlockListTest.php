<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Integration;

use AppConnect\Account\AppBlockList;

/** The block list answers, lists and forgets. */
final class AppBlockListTest extends IntegrationTestCase
{
    public function testTheBlockListAnswersAndForgets(): void
    {
        $db = \DBManager::get();
        $db->execute('INSERT INTO `app_connect_blocked_users` VALUES (?, ?, ?), (?, ?, ?)', ['user1', 'root1', 10, 'user2', 'root1', 20]);

        self::assertTrue(AppBlockList::isBlocked('user1'));
        self::assertFalse(AppBlockList::isBlocked('user3'));
        self::assertFalse(AppBlockList::isBlocked(''));
        self::assertSame(['user2', 'user1'], array_column(AppBlockList::all(), 'user_id'));
        self::assertSame([['user_id' => 'user1', 'blocked_at' => 10]], array_map(
            static fn (array $row): array => ['user_id' => (string) $row['user_id'], 'blocked_at' => (int) $row['blocked_at']],
            AppBlockList::exportRows('user1')
        ));

        AppBlockList::forgetUser('root1');
        self::assertSame(['', ''], array_column(AppBlockList::all(), 'blocked_by'), 'a deleted root leaves no id behind');
        AppBlockList::forgetUser('user1');
        self::assertFalse(AppBlockList::isBlocked('user1'));
    }
}
