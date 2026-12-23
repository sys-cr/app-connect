<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Integration;

use AppConnect\Attestation\DatabaseChallengeStore;
use AppConnect\Attestation\DeviceKey;
use AppConnect\Devices\PendingAttestations;

/** Challenges work once, also at once from many processes; pending keys wait for their device. */
final class AttestationStorageTest extends IntegrationTestCase
{
    public function testAChallengeUsedTenTimesAtOnceWorksOnce(): void
    {
        $challenge = (new DatabaseChallengeStore())->issue(time());

        $results = $this->concurrently(10, static fn (): ?string
            => (new DatabaseChallengeStore())->consume($challenge, time()) ? 'used' : null);

        self::assertSame(['used'], array_values(array_filter($results)));
        self::assertFalse((new DatabaseChallengeStore())->consume($challenge, time()));
    }

    public function testOnlyTheHashIsStoredAndExpiredChallengesGo(): void
    {
        $store = new DatabaseChallengeStore();
        $challenge = $store->issue(1000);

        $stored = \DBManager::get()->fetchColumn('SELECT `challenge_hash` FROM `app_connect_attestation_challenges`');
        self::assertSame(hash('sha256', $challenge), $stored);
        self::assertFalse($store->consume($challenge, 1301));
        self::assertSame(1, $store->purge(1301));
    }

    public function testAPendingKeyIsTakenOnceAndExpires(): void
    {
        $pending = new PendingAttestations();
        $key = new DeviceKey('apple-appattest', 'apple', "\x30\x59key", 'a2V5', 0, 1000);
        $pending->store('at-1', $key, 2000);
        $pending->store('at-2', $key, 1500);

        self::assertNull($pending->take('at-1', 2001));
        self::assertEquals($key, $pending->take('at-1', 1999));
        self::assertNull($pending->take('at-1', 1999));
        self::assertSame(1, $pending->purge(1600));
        self::assertNull($pending->take('at-2', 1400));
    }

    public function testTheDeviceRowHasTheKeyColumns(): void
    {
        $columns = array_column(\DBManager::get()->fetchAll('SHOW COLUMNS FROM `app_connect_devices`'), 'Field');

        foreach (array_keys((new DeviceKey('android-key', 'rkp', 'k', null, null, 1))->columns()) as $column) {
            self::assertContains($column, $columns);
        }
    }
}
