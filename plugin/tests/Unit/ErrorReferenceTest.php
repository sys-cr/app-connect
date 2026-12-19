<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Usage\ErrorReference;
use PHPUnit\Framework\TestCase;

/**
 * The reference the app, the error log and the server-log marker share is
 * ten random hex characters and carries nothing about the request.
 */
final class ErrorReferenceTest extends TestCase
{
    public function testGeneratesTenLowercaseHexCharacters(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{10}$/', ErrorReference::generate());
    }

    public function testGeneratesAFreshReferenceEachTime(): void
    {
        $references = [];
        for ($i = 0; $i < 50; $i++) {
            $references[] = ErrorReference::generate();
        }

        self::assertCount(50, array_unique($references), 'the references do not repeat');
    }
}
