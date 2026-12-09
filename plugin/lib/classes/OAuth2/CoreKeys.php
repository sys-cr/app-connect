<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Translation;

/**
 * The core's OAuth2 keys in config/oauth2 (private key, public key,
 * encryption key). Without them the core issues no token and every sign-in
 * from the app fails; Stud.IP does not create them by itself. The check is
 * the core's own ({@see \Studip\OAuth2\SetupInformation}), the same as on
 * Admin → System → OAuth2.
 */
final class CoreKeys
{
    /**
     * The files that are missing or that the web server cannot read.
     *
     * @param iterable<array{0: string, 1: bool, 2: bool}> $keys file name, exists, readable
     * @return list<string>
     */
    public static function problems(iterable $keys): array
    {
        $problems = [];
        foreach ($keys as [$filename, $exists, $readable]) {
            if (!$exists || !$readable) {
                $problems[] = $filename;
            }
        }
        return $problems;
    }

    /** @return list<string> the problems of the running Stud.IP */
    public static function currentProblems(): array
    {
        $setup = (new \Studip\OAuth2\Container())->get(\Studip\OAuth2\SetupInformation::class);
        $keys = [];
        foreach ([$setup->privateKey(), $setup->publicKey(), $setup->encryptionKey()] as $key) {
            // A web server process keeps resolved paths for a while; a key
            // created or removed since must show at once.
            clearstatcache(true, (string) $key->filename());
            $keys[] = [(string) $key->filename(), (bool) $key->exists(), (bool) $key->isReadable()];
        }
        return self::problems($keys);
    }

    /**
     * Why switching on failed. Names no files or paths: the page is no place
     * for the server's layout; the operator manual has the steps.
     */
    public static function switchOnRefused(): string
    {
        return Translation::text('Die App-Verbindung bleibt aus: Die OAuth2-Schlüssel von Stud.IP fehlen oder sind nicht lesbar. Siehe Betreiberhandbuch, „Fehlerbehebung“.');
    }

    /** The notice for root while the connection is on but keys are missing; names no paths either. */
    public static function signInFails(): string
    {
        return Translation::text('Die App kann sich nicht anmelden: Die OAuth2-Schlüssel von Stud.IP fehlen oder sind nicht lesbar. Siehe Betreiberhandbuch, „Fehlerbehebung“.');
    }

    private function __construct()
    {
    }
}
