<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Attestation\AttestationFailure;
use AppConnect\Attestation\RevocationList;
use PHPUnit\Framework\TestCase;

final class RevocationListTest extends TestCase
{
    public function testReadsGooglesFormat(): void
    {
        $list = RevocationList::fromJson(
            '{"entries": {"cc1a391fa2d595cd36f20144f03666c": {"status": "REVOKED", "reason": "KEY_COMPROMISE"},'
            . ' "6681152659205225093": {"status": "REVOKED"}}}',
            1000
        );

        self::assertSame(2, $list->count());
        self::assertTrue($list->isRevoked('0CC1A391FA2D595CD36F20144F03666C'));
        self::assertTrue($list->isRevoked('6681152659205225093'));
        self::assertFalse($list->isRevoked('6681152659205225094'));
        self::assertSame(1000, $list->fetchedAt);
    }

    public function testAgeAndFreshness(): void
    {
        $list = RevocationList::fromSerials([], 0);

        self::assertSame(7, $list->ageDays(7 * 86400 + 5));
        self::assertTrue($list->isFresh(7 * 86400));
        self::assertFalse($list->isFresh(7 * 86400 + 1));
    }

    public function testRefusesWhatIsNotAList(): void
    {
        foreach (['', '[]', '{"entries": 1}', '{"entries": {"not hex": {}}}'] as $json) {
            try {
                RevocationList::fromJson($json, 0);
                self::fail('Accepted ' . $json);
            } catch (AttestationFailure) {
                self::addToAssertionCount(1);
            }
        }
    }
}
