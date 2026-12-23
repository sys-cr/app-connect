<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/** A CBOR byte string, kept apart from text strings. */
final class CborBytes
{
    public function __construct(public readonly string $value)
    {
    }
}
