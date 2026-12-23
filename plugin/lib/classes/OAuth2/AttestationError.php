<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Attestation\AttestationRefused;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * The OAuth2 errors of a refused attestation (RFC 6749 § 5.2 allows own
 * error codes): HTTP 400 with `app_connect_attestation_required` or
 * `app_connect_attestation_invalid`. The description names no detail of the
 * check.
 */
final class AttestationError
{
    public static function from(AttestationRefused $refused): OAuthServerException
    {
        return $refused->error === AttestationRefused::REQUIRED
            ? new OAuthServerException('This instance requires an up-to-date Stud.App.', 13, AttestationRefused::REQUIRED, 400)
            : new OAuthServerException('The app or the device could not prove to be the Stud.App.', 14, AttestationRefused::INVALID, 400);
    }

    private function __construct()
    {
    }
}
