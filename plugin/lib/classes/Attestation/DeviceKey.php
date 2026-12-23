<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * The attested key of a device: what a device row and a pending
 * attestation keep (columns `attest_*`, `attested_at`). The public key is
 * stored as base64 of its DER SubjectPublicKeyInfo.
 */
final class DeviceKey
{
    public function __construct(
        public readonly string $format,
        public readonly string $chain,
        /** DER SubjectPublicKeyInfo. */
        public readonly string $publicKey,
        public readonly ?string $keyId,
        public readonly ?int $counter,
        public readonly int $attestedAt,
    ) {
    }

    public static function fromResult(AttestationResult $result, int $now): self
    {
        if (!$result->isValid() || $result->format === null || $result->publicKey === null) {
            throw new \LogicException('Only a valid attestation has a key');
        }
        return new self($result->format, $result->chain, $result->publicKey, $result->keyId, $result->counter, $now);
    }

    /**
     * The key of a stored row, null when it has none or it is unreadable.
     *
     * @param array<string, mixed> $row
     */
    public static function fromColumns(array $row): ?self
    {
        $format = $row['attest_format'] ?? null;
        $publicKey = is_string($row['attest_public_key'] ?? null) ? base64_decode($row['attest_public_key'], true) : false;
        if (!in_array($format, AttestationResult::FORMATS, true) || !is_string($publicKey) || $publicKey === '') {
            return null;
        }
        return new self(
            $format,
            is_string($row['attest_chain'] ?? null) ? $row['attest_chain'] : AttestationResult::CHAIN_NONE,
            $publicKey,
            is_string($row['attest_key_id'] ?? null) ? $row['attest_key_id'] : null,
            isset($row['attest_counter']) ? (int) $row['attest_counter'] : null,
            (int) ($row['attested_at'] ?? 0)
        );
    }

    /** @return array{attest_format: string, attest_key_id: string|null, attest_public_key: string, attest_counter: int|null, attest_chain: string, attested_at: int} */
    public function columns(): array
    {
        return [
            'attest_format' => $this->format,
            'attest_key_id' => $this->keyId,
            'attest_public_key' => base64_encode($this->publicKey),
            'attest_counter' => $this->counter,
            'attest_chain' => $this->chain,
            'attested_at' => $this->attestedAt,
        ];
    }

    public function withCounter(?int $counter): self
    {
        return new self($this->format, $this->chain, $this->publicKey, $this->keyId, $counter, $this->attestedAt);
    }
}
