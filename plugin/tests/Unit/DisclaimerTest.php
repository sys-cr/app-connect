<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Connect\Disclaimer;
use PHPUnit\Framework\TestCase;

/** The page and the discovery show the same notice, or both none. */
final class DisclaimerTest extends TestCase
{
    public function testEnglishFallsBackToGerman(): void
    {
        $notice = Disclaimer::from(['disclaimer' => " Drittanwendung.\n "]);
        self::assertSame('Drittanwendung.', $notice?->text('de_DE'));
        self::assertSame('Drittanwendung.', $notice?->text('en_GB'));
        self::assertSame('Third party.', Disclaimer::from(['disclaimer' => 'x', 'disclaimerEn' => 'Third party.'])?->text('en_GB'));
        self::assertSame('x', Disclaimer::from(['disclaimer' => 'x', 'disclaimerEn' => 'Third party.'])?->text(''));
    }

    public function testNothingIsShownWithoutAUsableGermanText(): void
    {
        self::assertNull(Disclaimer::from([]));
        self::assertNull(Disclaimer::from(['disclaimerEn' => 'Third party.']));
        self::assertNull(Disclaimer::from(['disclaimer' => str_repeat('ä', Disclaimer::MAX_LENGTH + 1)]));
        self::assertNotNull(Disclaimer::from(['disclaimer' => str_repeat('ä', Disclaimer::MAX_LENGTH)]));
    }

    public function testTheVersionFollowsBothTexts(): void
    {
        $version = Disclaimer::from(['disclaimer' => 'a'])?->version();
        self::assertNotSame($version, Disclaimer::from(['disclaimer' => 'b'])?->version());
        self::assertNotSame($version, Disclaimer::from(['disclaimer' => 'a', 'disclaimerEn' => 'b'])?->version());
        self::assertLessThanOrEqual(64, strlen((string) $version));
    }
}
