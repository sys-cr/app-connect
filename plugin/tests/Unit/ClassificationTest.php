<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Usage\Classification;
use PHPUnit\Framework\TestCase;

/**
 * The category tells a correct rejection from a real problem, and only a real
 * problem goes to the error log.
 */
final class ClassificationTest extends TestCase
{
    public function testBelow400IsOk(): void
    {
        self::assertSame(Classification::OK, Classification::of(200, ''));
        self::assertSame(Classification::OK, Classification::of(304, ''));
        self::assertSame(Classification::OK, Classification::of(201, 'app-connect-feature-off'));
    }

    public function testTokenRefreshAndRateLimitAreRefused(): void
    {
        self::assertSame(Classification::REFUSED, Classification::of(401, ''));
        self::assertSame(Classification::REFUSED, Classification::of(429, ''));
        self::assertSame(Classification::REFUSED, Classification::of(429, 'app-connect-too-many-requests'));
    }

    public function testKnownPolicyRejectionsAreRefused(): void
    {
        foreach (Classification::REFUSED_CODES as $code) {
            self::assertSame(Classification::REFUSED, Classification::of(403, $code), $code);
        }
    }

    public function testOAuthErrorsOfTheTokenEndpointAreRefused(): void
    {
        self::assertSame(Classification::REFUSED, Classification::of(400, 'oauth-invalid-grant'));
        self::assertSame(Classification::ERROR, Classification::of(500, 'oauth-server-error'));
    }

    public function testPluginValidationFourxxIsAnError(): void
    {
        self::assertSame(Classification::ERROR, Classification::of(422, 'app-connect-invalid-timestamp'));
        self::assertSame(Classification::ERROR, Classification::of(400, 'app-connect-invalid-device'));
        self::assertSame(Classification::ERROR, Classification::of(400, 'app-connect-invalid-body'));
    }

    public function testFourxxWithoutReasonIsUnclear(): void
    {
        self::assertSame(Classification::UNCLEAR, Classification::of(404, ''));
        self::assertSame(Classification::UNCLEAR, Classification::of(409, ''));
    }

    public function testEveryFivexxIsAnError(): void
    {
        self::assertSame(Classification::ERROR, Classification::of(500, ''));
        self::assertSame(Classification::ERROR, Classification::of(503, 'app-connect-ical-key-failed'));
    }

    public function testOnlyErrorsBelongInTheLog(): void
    {
        self::assertTrue(Classification::isError(500, ''));
        self::assertTrue(Classification::isError(422, 'app-connect-invalid-timestamp'));
        self::assertFalse(Classification::isError(403, 'app-connect-feature-off'));
        self::assertFalse(Classification::isError(404, ''));
        self::assertFalse(Classification::isError(200, ''));
        self::assertFalse(Classification::isError(401, ''));
    }
}
