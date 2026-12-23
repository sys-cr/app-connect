<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * The challenges handed out for attestations: 32 random bytes, valid for
 * {@see self::TTL} seconds and once. Only their SHA-256 is stored.
 */
abstract class ChallengeStore
{
    public const TTL = 300;
    public const BYTES = 32;

    /** A new challenge as base64url text. */
    public function issue(int $now): string
    {
        $challenge = Base64Url::encode(random_bytes(self::BYTES));
        $this->store(hash('sha256', $challenge), $now + self::TTL);
        return $challenge;
    }

    /** Uses up $challenge; false when it is unknown, used or expired. */
    public function consume(string $challenge, int $now): bool
    {
        return $this->markUsed(hash('sha256', $challenge), $now);
    }

    /** Deletes expired challenges; returns how many. */
    abstract public function purge(int $now): int;

    abstract protected function store(string $hash, int $expiresAt): void;

    abstract protected function markUsed(string $hash, int $now): bool;
}
