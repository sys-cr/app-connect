<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

/**
 * Compares client ids the way the core finds a client.
 *
 * `oauth2_clients.id` is a number, so the database compares the id of a
 * request with it as a number: "07" and "7.0" both name client 7. The core
 * keeps the spelling of the request, also as the audience of the token.
 */
final class ClientId
{
    /** Whether the core takes $given for the client $clientId. */
    public static function names(mixed $given, string $clientId): bool
    {
        return is_scalar($given) && (float) $given === (float) $clientId;
    }

    private function __construct()
    {
    }
}
