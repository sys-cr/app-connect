<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Usage\ErrorContext;
use PHPUnit\Framework\TestCase;

/**
 * The error the plugin returned is carried from the route handler to the
 * counting after the response, and a later note of the same request wins.
 */
final class ErrorContextTest extends TestCase
{
    protected function setUp(): void
    {
        ErrorContext::reset();
    }

    protected function tearDown(): void
    {
        ErrorContext::reset();
    }

    public function testNothingIsNotedByDefault(): void
    {
        self::assertSame('', ErrorContext::code());
        self::assertSame('', ErrorContext::title());
        self::assertSame('', ErrorContext::reference());
    }

    public function testANoteIsKept(): void
    {
        ErrorContext::note(422, 'app-connect-invalid-timestamp', 'since must be a unix timestamp', 'a1b2c3d4e5');

        self::assertSame('app-connect-invalid-timestamp', ErrorContext::code());
        self::assertSame('since must be a unix timestamp', ErrorContext::title());
        self::assertSame('a1b2c3d4e5', ErrorContext::reference());
    }

    public function testALaterNoteReplacesTheEarlierOne(): void
    {
        ErrorContext::note(403, 'app-connect-feature-off', 'off', '');
        ErrorContext::note(500, 'app-connect-ical-key-failed', 'failed', 'ffffffffff');

        self::assertSame('app-connect-ical-key-failed', ErrorContext::code());
        self::assertSame('ffffffffff', ErrorContext::reference());
    }

    public function testResetForgetsTheNote(): void
    {
        ErrorContext::note(500, 'x', 'y', 'z');
        ErrorContext::reset();

        self::assertSame('', ErrorContext::code());
        self::assertSame('', ErrorContext::reference());
    }
}
