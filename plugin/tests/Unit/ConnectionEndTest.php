<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Devices\ConnectionAge;
use AppConnect\Devices\ReplacedTokens;
use AppConnect\Mail\ConnectionEndedMail;
use PHPUnit\Framework\TestCase;

/** The rules that end a connection: maximum age, used-up tokens, and the mail. */
final class ConnectionEndTest extends TestCase
{
    public function testTheMaximumAgeIsReadSafely(): void
    {
        self::assertSame(0, ConnectionAge::days(null));
        self::assertSame(0, ConnectionAge::days('none'));
        self::assertSame(0, ConnectionAge::days(-5));
        self::assertSame(180, ConnectionAge::days(' 180 '));
        self::assertSame(ConnectionAge::MAX_DAYS, ConnectionAge::days(100000));
    }

    public function testAConnectionIsTooOldFromItsLastDay(): void
    {
        $paired = 1_800_000_000;

        self::assertFalse(ConnectionAge::isOver($paired, 0, $paired + 999 * 86400), 'no limit');
        self::assertFalse(ConnectionAge::isOver($paired, 30, $paired + 30 * 86400 - 1));
        self::assertTrue(ConnectionAge::isOver($paired, 30, $paired + 30 * 86400));
    }

    public function testARepeatWithinTheGraceIsARetry(): void
    {
        $replaced = 1_800_000_000;

        self::assertFalse(ReplacedTokens::isReuse($replaced, $replaced + ReplacedTokens::GRACE_SECONDS));
        self::assertTrue(ReplacedTokens::isReuse($replaced, $replaced + ReplacedTokens::GRACE_SECONDS + 1));
    }

    public function testTheMailNamesTheDeviceAndLeadsToTheProfilePage(): void
    {
        $texts = ConnectionEndedMail::texts('Adas iPhone', 1_790_000_000, 'https://studip.example.org/plugins.php/appconnect/connect');

        self::assertSame('Verbindung der App beendet', $texts['subject']);
        self::assertStringContainsString('Gerät: Adas iPhone', $texts['body']);
        self::assertStringContainsString("https://studip.example.org/plugins.php/appconnect/connect\n", $texts['body']);
        self::assertStringNotContainsString('Kalender', $texts['body']);
    }

    public function testWithACalendarKeyTheMailNamesThePageToResetIt(): void
    {
        $page = 'https://studip.example.org/dispatch.php/calendar/calendar/publish';
        $texts = ConnectionEndedMail::texts('Adas iPhone', 1_790_000_000, 'https://studip.example.org/plugins.php/appconnect/connect', $page);

        self::assertStringContainsString('Adresse Ihres Kalenders zurück', $texts['body']);
        self::assertStringEndsWith($page . "\n", $texts['body']);
    }
}
