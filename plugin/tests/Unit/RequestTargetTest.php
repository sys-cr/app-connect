<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Http\RequestTarget;
use PHPUnit\Framework\TestCase;

/** The script and the decoded path count, never the spelling of the address. */
final class RequestTargetTest extends TestCase
{
    public function testTheJsonApiIsRecognisedWhateverTheAddressLooksLike(): void
    {
        foreach ([
            '/jsonapi.php/v1/users/me', '/jsonapi%2Ephp/v1/users/me', '/json%61pi.php/v1/users/me',
            '//jsonapi.php/v1/users/me', '/studip//jsonapi.php//v1/users/me', 'https://example.org/jsonapi.php/v1/users/me',
        ] as $uri) {
            self::assertTrue((new RequestTarget(['REQUEST_URI' => $uri]))->isJsonApi(), $uri . ' by its path');
            self::assertTrue((new RequestTarget([
                'REQUEST_URI' => '/anything', 'SCRIPT_FILENAME' => '/srv/studip/public/jsonapi.php',
            ]))->isJsonApi(), 'by the script');
        }
        self::assertFalse((new RequestTarget(['REQUEST_URI' => '/dispatch.php/start?to=/jsonapi.php/v1']))->isJsonApi(), 'not in the query');
        self::assertFalse((new RequestTarget([]))->isJsonApi());
    }

    public function testOnlyTheScriptCountsForAnException(): void
    {
        self::assertTrue((new RequestTarget(['SCRIPT_FILENAME' => '/srv/public/jsonapi.php']))->runsJsonApi());
        self::assertFalse((new RequestTarget([
            'SCRIPT_FILENAME' => '/srv/public/dispatch.php',
            'REQUEST_URI' => '/jsonapi.php/../dispatch.php/api/oauth2/token',
            'PHP_SELF' => '/dispatch.php/jsonapi.php/',
        ]))->runsJsonApi());
        self::assertFalse((new RequestTarget(['SCRIPT_FILENAME' => '/srv/public/jsonapi.php.bak']))->runsJsonApi());
    }

    public function testThePathIsDecodedOnceWithoutQueryAndRepeatedSlashes(): void
    {
        self::assertSame('/jsonapi.php/v1/a b', (new RequestTarget(['REQUEST_URI' => '//jsonapi.php///v1/a%20b?x=//y#z']))->path());
        self::assertSame('/a%2Fb', (new RequestTarget(['REQUEST_URI' => '/a%252Fb']))->path());
        self::assertSame('', (new RequestTarget(['REQUEST_URI' => ['x']]))->path());
    }
}
