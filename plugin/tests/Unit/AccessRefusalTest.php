<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Account\AccessRefusal;
use AppConnect\OAuth2\AccountRefusal;
use League\OAuth2\Server\Exception\OAuthServerException;
use PHPUnit\Framework\TestCase;

/** The refusal names its reason next to the unchanged OAuth2 error. */
final class AccessRefusalTest extends TestCase
{
    public function testABlockComesBeforeTheRole(): void
    {
        self::assertSame(AccessRefusal::BLOCKED, AccessRefusal::code(true, false));
        self::assertSame(AccessRefusal::BLOCKED, AccessRefusal::code(true, true));
        self::assertSame(AccessRefusal::PRIVILEGED, AccessRefusal::code(false, false));
        self::assertNull(AccessRefusal::code(false, true));
        self::assertNull(AccessRefusal::codeFor(null));
    }

    public function testTheOAuthErrorStaysAndCarriesTheCode(): void
    {
        if (!class_exists(OAuthServerException::class)) {
            self::markTestSkipped('league/oauth2-server comes with the core');
        }
        $plain = OAuthServerException::invalidRefreshToken()->getPayload();
        $error = AccountRefusal::withCode(OAuthServerException::invalidRefreshToken(), AccessRefusal::BLOCKED);
        self::assertSame($plain + ['app_connect_code' => 'app-connect-access-blocked'], $error->getPayload());
        self::assertSame($plain, AccountRefusal::withCode(OAuthServerException::invalidRefreshToken(), null)->getPayload());
    }
}
