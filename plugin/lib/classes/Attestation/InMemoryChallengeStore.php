<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/** {@see ChallengeStore} in memory, for tests. */
final class InMemoryChallengeStore extends ChallengeStore
{
    /** @var array<string, array{expiresAt: int, used: bool}> */
    private array $challenges = [];

    /** Registers a known challenge, as if it had been issued. */
    public function add(string $challenge, int $expiresAt): void
    {
        $this->store(hash('sha256', $challenge), $expiresAt);
    }

    public function purge(int $now): int
    {
        $before = count($this->challenges);
        $this->challenges = array_filter($this->challenges, static fn (array $entry): bool => $entry['expiresAt'] >= $now);
        return $before - count($this->challenges);
    }

    protected function store(string $hash, int $expiresAt): void
    {
        $this->challenges[$hash] = ['expiresAt' => $expiresAt, 'used' => false];
    }

    protected function markUsed(string $hash, int $now): bool
    {
        $entry = $this->challenges[$hash] ?? null;
        if ($entry === null || $entry['used'] || $entry['expiresAt'] < $now) {
            return false;
        }
        $this->challenges[$hash]['used'] = true;
        return true;
    }
}
