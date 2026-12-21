<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;

/**
 * The token answer of a pairing. When the person confirmed the operator's
 * notice while creating the code, it names the confirmed version, and the app
 * does not ask for it again.
 */
final class PairingTokenResponse extends BearerTokenResponse
{
    /** Additional member of the token answer (RFC 6749 § 5.1 has clients ignore unknown ones). */
    public const DISCLAIMER = 'app_connect_disclaimer';

    public function __construct(private readonly ?string $confirmedDisclaimer)
    {
    }

    /** @return array<string, string> */
    protected function getExtraParams(AccessTokenEntityInterface $accessToken)
    {
        return $this->confirmedDisclaimer === null ? [] : [self::DISCLAIMER => $this->confirmedDisclaimer];
    }
}
