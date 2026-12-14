<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\OAuth2\CoreKeys;
use PHPUnit\Framework\TestCase;

/** Without the core's OAuth2 keys no token can be issued (#50). */
final class CoreKeysTest extends TestCase
{
    public function testMissingAndUnreadableKeysAreProblems(): void
    {
        self::assertSame(['/s/config/oauth2/private.key', '/s/config/oauth2/encryption_key.php'], CoreKeys::problems([
            ['/s/config/oauth2/private.key', false, false],
            ['/s/config/oauth2/public.key', true, true],
            ['/s/config/oauth2/encryption_key.php', true, false],
        ]));
        self::assertSame([], CoreKeys::problems([['/s/config/oauth2/public.key', true, true]]));
    }

    public function testTheMessagesPointToTheManualWithoutPaths(): void
    {
        foreach ([CoreKeys::switchOnRefused(), CoreKeys::signInFails()] as $text) {
            self::assertDoesNotMatchRegularExpression('~/|\\.key|\\.php~', $text, 'no paths or file names on the page');
            self::assertStringContainsString('Fehlerbehebung', $text);
            self::assertStringNotContainsString('oauth2:keys', $text, 'how to create them is up to the operators');
            self::assertStringNotContainsString('—', $text);
        }
    }

    public function testSwitchingOnAndTheConnectPageCheckTheKeys(): void
    {
        $listener = (string) file_get_contents(__DIR__ . '/../../lib/classes/Settings/OperatorConfigListener.php');
        $controller = (string) file_get_contents(__DIR__ . '/../../controllers/connect.php');

        self::assertStringContainsString('CoreKeys::currentProblems()', $listener);
        self::assertStringContainsString('CoreKeys::currentProblems()', $controller);
    }
}
