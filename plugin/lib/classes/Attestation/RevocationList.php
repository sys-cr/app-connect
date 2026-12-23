<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/**
 * Google's list of revoked attestation certificates
 * (https://android.googleapis.com/attestation/status) as the cron job last
 * fetched it: serial numbers in lower-case hex, and when it was fetched.
 */
final class RevocationList
{
    /** Older than this, factory chains cannot be trusted any more. */
    public const MAX_AGE_DAYS = 7;
    /** Google's list holds under two thousand entries; far more means something else answered. */
    private const MAX_ENTRIES = 100000;

    /**
     * @param array<string, true> $serials
     */
    private function __construct(private readonly array $serials, public readonly int $fetchedAt)
    {
    }

    /**
     * The list from Google's JSON, `{"entries": {"<serial>": {...}}}`.
     *
     * @throws AttestationFailure when the document is not such a list
     */
    public static function fromJson(string $json, int $fetchedAt): self
    {
        $document = json_decode($json, true);
        if (!is_array($document) || !is_array($document['entries'] ?? null)) {
            throw new AttestationFailure('revocation-list-structure');
        }
        return self::fromSerials(array_map('strval', array_keys($document['entries'])), $fetchedAt);
    }

    /**
     * @param list<string> $serials
     * @throws AttestationFailure
     */
    public static function fromSerials(array $serials, int $fetchedAt): self
    {
        if (count($serials) > self::MAX_ENTRIES) {
            throw new AttestationFailure('revocation-list-size');
        }
        $set = [];
        foreach ($serials as $serial) {
            $serial = strtolower($serial);
            if (preg_match('/^[0-9a-f]{1,128}$/', $serial) !== 1) {
                throw new AttestationFailure('revocation-list-serial');
            }
            $set[ltrim($serial, '0') ?: '0'] = true;
        }
        return new self($set, $fetchedAt);
    }

    public function isRevoked(string $serialHex): bool
    {
        return isset($this->serials[strtolower(ltrim($serialHex, '0') ?: '0')]);
    }

    public function ageDays(int $now): int
    {
        return max(0, intdiv($now - $this->fetchedAt, 86400));
    }

    public function isFresh(int $now): bool
    {
        return $now - $this->fetchedAt <= self::MAX_AGE_DAYS * 86400;
    }

    /** @return list<string> */
    public function serials(): array
    {
        return array_map('strval', array_keys($this->serials));
    }

    public function count(): int
    {
        return count($this->serials);
    }
}
