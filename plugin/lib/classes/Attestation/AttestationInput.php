<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * The attestation fields of a token request (contract/attestation.md):
 * `attestation_format`, `attestation_challenge`, `attestation` and, for
 * App Attest, `attestation_key_id`; and the fields of a refresh signature,
 * `device_proof_format`, `device_proof_time` and `device_proof`.
 */
final class AttestationInput
{
    /** A whole attestation is at most this long as text. */
    private const MAX_LENGTH = 65536;

    /**
     * @param list<string> $chain Android: DER certificates, key's first
     */
    private function __construct(
        public readonly string $format,
        public readonly string $challenge,
        public readonly string $object,
        public readonly array $chain,
        public readonly ?string $keyId,
    ) {
    }

    /** Whether the request names an attestation at all. */
    public static function isPresent(array $params): bool
    {
        return isset($params['attestation_format']) || isset($params['attestation']);
    }

    /**
     * The attestation of $params; null when it is malformed.
     *
     * @param array<mixed> $params
     */
    public static function attestation(array $params): ?self
    {
        $format = $params['attestation_format'] ?? null;
        $challenge = $params['attestation_challenge'] ?? null;
        $text = $params['attestation'] ?? null;
        if (!in_array($format, AttestationResult::FORMATS, true) || !is_string($challenge) || strlen($challenge) > 64
            || Base64Url::decode($challenge) === null || !is_string($text) || $text === '' || strlen($text) > self::MAX_LENGTH) {
            return null;
        }
        if ($format === AttestationResult::FORMAT_APPLE) {
            $object = Base64Url::decode($text);
            $keyId = $params['attestation_key_id'] ?? null;
            if ($object === null || !is_string($keyId) || strlen($keyId) > 64) {
                return null;
            }
            return new self($format, $challenge, $object, [], $keyId);
        }
        $chain = [];
        foreach (explode('.', $text) as $part) {
            $der = Base64Url::decode($part);
            if ($der === null || $der === '') {
                return null;
            }
            $chain[] = $der;
        }
        return new self($format, $challenge, '', $chain, null);
    }

    /** The decoded challenge bytes. */
    public function challengeBytes(): string
    {
        return (string) Base64Url::decode($this->challenge);
    }

    /** Whether the request carries a refresh signature. */
    public static function hasProof(array $params): bool
    {
        return isset($params['device_proof']) || isset($params['device_proof_format']);
    }

    /**
     * The refresh signature of $params: format, time and the signature
     * bytes; null when it is malformed.
     *
     * @param array<mixed> $params
     * @return array{format: string, time: int, proof: string}|null
     */
    public static function proof(array $params): ?array
    {
        $format = $params['device_proof_format'] ?? null;
        $time = $params['device_proof_time'] ?? null;
        $proof = Base64Url::decode($params['device_proof'] ?? null);
        if (!in_array($format, AttestationResult::FORMATS, true) || !is_string($time) || preg_match('/^\d{1,12}$/', $time) !== 1
            || $proof === null || $proof === '' || strlen($proof) > self::MAX_LENGTH) {
            return null;
        }
        return ['format' => $format, 'time' => (int) $time, 'proof' => $proof];
    }
}
