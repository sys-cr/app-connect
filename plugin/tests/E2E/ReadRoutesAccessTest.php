<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * The reading routes of the plugin answer the app's token only, not a
 * password or a web session (contract/route-access.md).
 */
final class ReadRoutesAccessTest extends E2ETestCase
{
    private const PASSWORD_USER = 'e2e_password';

    private const ROUTES = [
        'jsonapi.php/v1/app-connect/user-events',
        'jsonapi.php/v1/app-connect/course-dates/places',
        'jsonapi.php/v1/app-connect/user-language',
    ];

    protected function setUp(): void
    {
        self::helper('config', 'APP_CONNECT_FEATURE_USER_EVENTS', 'true');
        self::helper('config', 'APP_CONNECT_FEATURE_EVENT_PLACES', 'true');
    }

    public function testHttpBasicGetsNothing(): void
    {
        $basic = 'Authorization: Basic ' . base64_encode(self::PASSWORD_USER . ':testing');
        foreach (self::ROUTES as $route) {
            $answer = self::request('GET', self::url($route), null, [$basic]);
            self::assertSame(401, $answer->status, $route . ' ' . $answer->body);
            self::assertSame('app-connect-token-required', $answer->json()['errors'][0]['code'] ?? null, $route);
        }
    }

    public function testTheAppTokenPasses(): void
    {
        $bearer = 'Authorization: Bearer ' . self::pair(self::PASSWORD_USER)['access_token'];
        foreach (self::ROUTES as $route) {
            $answer = self::request('GET', self::url($route), null, [$bearer]);
            self::assertNotContains($answer->status, [401, 403], $route . ' ' . $answer->body);
        }
    }
}
