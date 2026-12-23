<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * The token request is refused under enforce: the proof is missing
 * ({@see self::REQUIRED}) or does not hold ({@see self::INVALID}). The
 * token endpoint answers with the OAuth2 error of the same name.
 */
final class AttestationRefused extends \RuntimeException
{
    public const REQUIRED = 'app_connect_attestation_required';
    public const INVALID = 'app_connect_attestation_invalid';

    public function __construct(public readonly string $error)
    {
        parent::__construct($error);
    }
}
