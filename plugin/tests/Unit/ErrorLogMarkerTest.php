<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Usage\ErrorLog;
use PHPUnit\Framework\TestCase;

/**
 * The marker line for the server's PHP error log carries the reference,
 * status, method and route pattern, so a search for the reference finds the
 * core's stack trace next to it. It names no person and no concrete id.
 */
final class ErrorLogMarkerTest extends TestCase
{
    public function testTheMarkerHoldsReferenceStatusMethodAndRoutePattern(): void
    {
        $marker = ErrorLog::marker('b6d3e85fcd', 500, 'GET', '/v1/users/{id}');

        self::assertSame('app-connect error [b6d3e85fcd] 500 GET /v1/users/{id}', $marker);
    }

    public function testTheMarkerKeepsTheRoutePatternSoItNamesNoId(): void
    {
        $marker = ErrorLog::marker('ffffffffff', 500, 'GET', '/v1/users/{id}');

        self::assertStringContainsString('{id}', $marker, 'the pattern, not a concrete id');
        self::assertStringStartsWith('app-connect error ', $marker, 'greppable prefix');
    }
}
