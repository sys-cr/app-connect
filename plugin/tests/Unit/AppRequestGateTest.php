<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Account\AccessRefusal;
use AppConnect\Account\AppRequestGate;
use PHPUnit\Framework\TestCase;

/** What the gate answers for a request with a token of the app client. */
final class AppRequestGateTest extends TestCase
{
    public function testAUsableAccountPasses(): void
    {
        self::assertNull(AppRequestGate::refusal(static fn (): array => [false, true, true], self::noRevocation(...)));
    }

    public function testABlockedPersonIsRefusedAndTheTokenRevoked(): void
    {
        $revoked = 0;
        $refusal = AppRequestGate::refusal(
            static fn (): array => [true, true, false],
            static function () use (&$revoked): void {
                $revoked++;
            }
        );

        self::assertSame([403, AccessRefusal::BLOCKED], array_slice((array) $refusal, 0, 2));
        self::assertSame(1, $revoked);
    }

    public function testTheBlockStandsWhenTheRevocationFails(): void
    {
        $refusal = AppRequestGate::refusal(
            static fn (): array => [true, true, false],
            static function (): void {
                throw new \RuntimeException('Deadlock found when trying to get lock');
            }
        );

        self::assertSame([403, AccessRefusal::BLOCKED], array_slice((array) $refusal, 0, 2));
    }

    public function testAPrivilegedAccountKeptOutIsRefusedWithoutRevocation(): void
    {
        $refusal = AppRequestGate::refusal(static fn (): array => [false, false, true], self::noRevocation(...));

        self::assertSame([403, AccessRefusal::PRIVILEGED], array_slice((array) $refusal, 0, 2));
    }

    public function testALockedExpiredOrInactiveAccountIsRefusedWithoutRevocation(): void
    {
        $refusal = AppRequestGate::refusal(static fn (): array => [false, true, false], self::noRevocation(...));

        self::assertSame([401, AppRequestGate::ACCOUNT_UNAVAILABLE], array_slice((array) $refusal, 0, 2));
    }

    public function testADeletedAccountIsRefusedAsUnavailableNotAsPrivileged(): void
    {
        $refusal = AppRequestGate::refusal(
            static fn (): array => [false, AppRequestGate::roleAllowed(null), false],
            self::noRevocation(...)
        );

        self::assertSame([401, AppRequestGate::ACCOUNT_UNAVAILABLE], array_slice((array) $refusal, 0, 2));
    }

    public function testAFailedCheckRefusesForNow(): void
    {
        $refusal = AppRequestGate::refusal(
            static function (): array {
                throw new \RuntimeException('MySQL server has gone away');
            },
            self::noRevocation(...)
        );

        self::assertSame([503, AppRequestGate::CHECK_FAILED], array_slice((array) $refusal, 0, 2));
    }

    private static function noRevocation(): void
    {
        self::fail('nothing to revoke');
    }
}
