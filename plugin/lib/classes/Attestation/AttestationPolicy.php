<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * What the operator's mode makes of an attestation at the three check
 * points (pairing, code exchange, refresh):
 *
 * - off: nothing is checked or counted, the fields are ignored;
 * - observe: checked and counted, never refused; valid keys are bound;
 * - enforce: checked and counted; a missing proof is refused as
 *   "required", any other failure as "invalid".
 *
 * Every check is counted once, anonymously, by $count.
 */
final class AttestationPolicy
{
    public const OFF = 'off';
    public const OBSERVE = 'observe';
    public const ENFORCE = 'enforce';

    public const POINT_PAIRING = 'pairing';
    public const POINT_CODE = 'code';
    public const POINT_REFRESH = 'refresh';

    /**
     * @param \Closure(string, AttestationResult, bool): void $count check point, result, refused
     */
    public function __construct(
        private readonly string $mode,
        private readonly bool $rkpOnly,
        private readonly ChallengeStore $challenges,
        private readonly AppAttestVerifier $appAttest,
        private readonly KeyAttestationVerifier $keyAttest,
        private readonly ?RevocationList $revocations,
        private readonly \Closure $count,
        private readonly int $now,
    ) {
    }

    public function isOff(): bool
    {
        return $this->mode === self::OFF;
    }

    /**
     * The attestation of a pairing or a code exchange: the key to bind, or
     * null when there is none to bind.
     *
     * @param array<mixed> $params the form parameters of the token request
     * @throws AttestationRefused under enforce
     */
    public function attest(string $point, array $params): ?DeviceKey
    {
        if ($this->isOff()) {
            return null;
        }
        $result = AttestationInput::isPresent($params) ? $this->verify($params) : AttestationResult::missing();
        $this->decide($point, $result);
        return $result->isValid() ? DeviceKey::fromResult($result, $this->now) : null;
    }

    /**
     * The signature of a refresh with the key bound to the device. A device
     * without a key may add one under observe, with the fields of an
     * attestation.
     *
     * @param array<mixed> $params
     * @throws AttestationRefused under enforce
     */
    public function refresh(array $params, string $clientId, string $refreshToken, ?DeviceKey $bound): RefreshCheck
    {
        if ($this->isOff()) {
            return new RefreshCheck(null, null);
        }
        if ($bound === null) {
            if ($this->mode === self::OBSERVE && AttestationInput::isPresent($params)) {
                $result = $this->verify($params);
                $this->decide(self::POINT_REFRESH, $result);
                return new RefreshCheck($result->isValid() ? DeviceKey::fromResult($result, $this->now) : null, null);
            }
            $this->decide(self::POINT_REFRESH, AttestationResult::missing());
            return new RefreshCheck(null, null);
        }
        if (!AttestationInput::hasProof($params)) {
            $this->decide(self::POINT_REFRESH, AttestationResult::missing());
            return new RefreshCheck(null, null);
        }
        $proof = AttestationInput::proof($params);
        try {
            if ($proof === null || $proof['format'] !== $bound->format) {
                throw new AttestationFailure('proof-malformed');
            }
            $counter = (new DeviceProof($this->appAttest))->verify(
                $proof['format'],
                $proof['proof'],
                $proof['time'],
                $this->now,
                $clientId,
                $refreshToken,
                $bound->publicKey,
                $bound->counter
            );
        } catch (AttestationFailure $failure) {
            $this->decide(self::POINT_REFRESH, AttestationResult::refused(
                AttestationResult::INVALID,
                $bound->format,
                $bound->chain,
                $failure->getMessage()
            ));
            return new RefreshCheck(null, null);
        }
        $this->decide(self::POINT_REFRESH, AttestationResult::valid($bound->format, $bound->chain, $bound->publicKey));
        return new RefreshCheck(null, $counter);
    }

    /** @param array<mixed> $params */
    private function verify(array $params): AttestationResult
    {
        $input = AttestationInput::attestation($params);
        $format = is_string($params['attestation_format'] ?? null) && in_array($params['attestation_format'], AttestationResult::FORMATS, true)
            ? $params['attestation_format'] : null;
        if ($input === null) {
            return AttestationResult::refused(AttestationResult::INVALID, $format, AttestationResult::CHAIN_NONE, 'input-malformed');
        }
        if (!$this->challenges->consume($input->challenge, $this->now)) {
            return AttestationResult::refused(AttestationResult::INVALID, $format, AttestationResult::CHAIN_NONE, 'challenge-unknown');
        }
        if ($input->format === AttestationResult::FORMAT_APPLE) {
            return $this->appAttest->attest($input->object, (string) $input->keyId, hash('sha256', $input->challengeBytes(), true), $this->now);
        }
        return $this->keyAttest->verify($input->chain, $input->challengeBytes(), $this->now, $this->revocations, $this->rkpOnly);
    }

    /** Counts the result and refuses it under enforce unless it is valid. */
    private function decide(string $point, AttestationResult $result): void
    {
        $refused = $this->mode === self::ENFORCE && !$result->isValid();
        ($this->count)($point, $result, $refused);
        if ($refused) {
            throw new AttestationRefused($result->result === AttestationResult::MISSING
                ? AttestationRefused::REQUIRED : AttestationRefused::INVALID);
        }
    }
}
