<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

use AppConnect\Settings\Settings;

/** The last fetched revocation list, kept in the plugin's settings table. */
final class RevocationStore
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function load(): ?RevocationList
    {
        $stored = $this->settings->arrayValue(Settings::REVOCATION_LIST);
        $serials = $stored['serials'] ?? null;
        $fetchedAt = $stored['fetchedAt'] ?? null;
        if (!is_array($serials) || !is_int($fetchedAt)) {
            return null;
        }
        try {
            return RevocationList::fromSerials(array_map('strval', array_values($serials)), $fetchedAt);
        } catch (AttestationFailure) {
            return null;
        }
    }

    public function save(RevocationList $list): void
    {
        $this->settings->set(Settings::REVOCATION_LIST, ['fetchedAt' => $list->fetchedAt, 'serials' => $list->serials()]);
    }
}
