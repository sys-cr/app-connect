<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/** What a refresh changes at the device: a key added under observe, or the new App Attest counter. */
final class RefreshCheck
{
    public function __construct(public readonly ?DeviceKey $newKey, public readonly ?int $counter)
    {
    }
}
