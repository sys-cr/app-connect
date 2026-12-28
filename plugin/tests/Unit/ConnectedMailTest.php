<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Mail\ConnectedMail;
use AppConnect\Mail\DeviceName;
use PHPUnit\Framework\TestCase;

final class ConnectedMailTest extends TestCase
{
    private const URL = 'https://studip.example.org/plugins.php/appconnect/connect';

    public function testGermanMailNamesDevicePlatformWayAndTheProfileLink(): void
    {
        $texts = ConnectedMail::texts('Adas iPhone', 'ios', 'pairing', 1_790_000_000, self::URL);

        self::assertSame('Gerät verbunden', $texts['subject']);
        self::assertStringContainsString('Gerät: Adas iPhone (iOS)', $texts['body']);
        self::assertStringContainsString('Verbunden per: QR-Code', $texts['body']);
        self::assertStringContainsString(self::URL, $texts['body']);
    }

    public function testBrowserSignInIsNamed(): void
    {
        $texts = ConnectedMail::texts('Pixel', 'android', 'browser', 1_790_000_000, self::URL);

        self::assertStringContainsString('Gerät: Pixel (Android)', $texts['body']);
        self::assertStringContainsString('Verbunden per: Browser-Anmeldung', $texts['body']);
    }

    public function testTheMailCarriesNoCodeOrAddress(): void
    {
        $texts = ConnectedMail::texts('Phone', 'ios', 'pairing', 1_790_000_000, self::URL);

        self::assertDoesNotMatchRegularExpression('/[0-9A-HJKMNP-TV-Z]{26}/', $texts['body']);
        self::assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $texts['body']);
    }

    public function testADeviceNameBringsNoLinkIntoTheMail(): void
    {
        self::assertSame('Problem https evil example login', DeviceName::forMail('Problem: https://evil.example/login'));
        self::assertSame('mail to me example org', DeviceName::forMail('mail to me@example.org'));
        self::assertSame('www evil example', DeviceName::forMail("www.evil.example"));
        self::assertSame('Adas iPhone 15.1 (St. Georg)', DeviceName::forMail('Adas iPhone 15.1 (St. Georg)'));
    }
}
