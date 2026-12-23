<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/**
 * The outcome of checking an attestation: the result, the kind of chain and,
 * for a valid one, the key to bind to the device.
 */
final class AttestationResult
{
    public const VALID = 'valid';
    public const MISSING = 'missing';
    public const INVALID = 'invalid';
    public const REVOKED = 'revoked';
    /** A factory chain while Google's revocation list is too old to rely on. */
    public const OUTDATED = 'outdated';

    public const CHAIN_APPLE = 'apple';
    public const CHAIN_RKP = 'rkp';
    public const CHAIN_FACTORY = 'factory';
    public const CHAIN_NONE = 'none';

    public const FORMAT_APPLE = 'apple-appattest';
    public const FORMAT_ANDROID = 'android-key';
    public const FORMATS = [self::FORMAT_APPLE, self::FORMAT_ANDROID];

    private function __construct(
        public readonly string $result,
        public readonly string $chain,
        public readonly ?string $format = null,
        /** DER SubjectPublicKeyInfo of the attested key. */
        public readonly ?string $publicKey = null,
        /** App Attest key id (base64), iOS only. */
        public readonly ?string $keyId = null,
        public readonly ?int $counter = null,
        /** Android's verified boot state (verified, self-signed, unverified, failed), counted only. */
        public readonly ?string $bootState = null,
        /** Internal reason of a refusal, for tests and logs. */
        public readonly ?string $reason = null,
    ) {
    }

    public static function valid(
        string $format,
        string $chain,
        string $publicKey,
        ?string $keyId = null,
        ?int $counter = null,
        ?string $bootState = null
    ): self {
        return new self(self::VALID, $chain, $format, $publicKey, $keyId, $counter, $bootState);
    }

    public static function missing(): self
    {
        return new self(self::MISSING, self::CHAIN_NONE);
    }

    public static function refused(string $result, ?string $format, string $chain, string $reason, ?string $bootState = null): self
    {
        return new self($result, $chain, $format, null, null, null, $bootState, $reason);
    }

    public function isValid(): bool
    {
        return $this->result === self::VALID;
    }

    /** The platform the format belongs to, for counting. */
    public function platform(): string
    {
        return match ($this->format) {
            self::FORMAT_APPLE => 'ios',
            self::FORMAT_ANDROID => 'android',
            default => 'unknown',
        };
    }
}
