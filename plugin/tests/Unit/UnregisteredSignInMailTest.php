<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Mail\UnregisteredSignInMail;
use PHPUnit\Framework\TestCase;

/** The mail about a sign-in that ended without a registered device. */
final class UnregisteredSignInMailTest extends TestCase
{
    public function testTheMailNamesTheTimeAndLeadsToTheProfilePage(): void
    {
        $texts = UnregisteredSignInMail::texts(1_790_000_000, 'https://studip.example.org/plugins.php/appconnect/connect');

        self::assertSame('Anmeldung der App beendet', $texts['subject']);
        self::assertStringContainsString(date('d.m.Y, H:i T', 1_790_000_000), $texts['body']);
        self::assertStringContainsString("https://studip.example.org/plugins.php/appconnect/connect\n", $texts['body']);
        self::assertStringContainsString('ändern Sie Ihr Passwort', $texts['body']);
    }
}
