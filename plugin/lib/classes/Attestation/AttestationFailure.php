<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/**
 * An attestation or a device proof that does not hold. The message is a
 * short internal reason for tests and logs; it never reaches the app.
 */
final class AttestationFailure extends \RuntimeException
{
}
