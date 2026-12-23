<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

/**
 * The signature a device puts on a token refresh with its attested key
 * (contract/attestation.md): over a message naming the client, the refresh
 * token (as its hash) and the time, so it fits this one refresh only.
 * iOS signs with an App Attest assertion, Android with SHA256withECDSA.
 */
final class DeviceProof
{
    public const VERSION_LINE = 'app-connect-refresh-v1';
    /** How far the device clock may be off, in seconds. */
    public const TIME_WINDOW = 300;

    public function __construct(private readonly AppAttestVerifier $appAttest)
    {
    }

    /** The signed message: four lines, each ended by "\n". */
    public static function message(string $clientId, string $refreshToken, int $time): string
    {
        return self::VERSION_LINE . "\n" . $clientId . "\n" . hash('sha256', $refreshToken) . "\n" . $time . "\n";
    }

    /**
     * Checks a proof against the key bound to the device and returns the
     * counter to store (App Attest only, null for Android).
     *
     * @throws AttestationFailure
     */
    public function verify(
        string $format,
        string $proof,
        int $time,
        int $now,
        string $clientId,
        string $refreshToken,
        string $publicKey,
        ?int $storedCounter
    ): ?int {
        if (abs($now - $time) > self::TIME_WINDOW) {
            throw new AttestationFailure('proof-time');
        }
        $message = self::message($clientId, $refreshToken, $time);
        if ($format === AttestationResult::FORMAT_APPLE) {
            return $this->appAttest->assert($proof, hash('sha256', $message, true), $publicKey, $storedCounter ?? 0);
        }
        if ($format !== AttestationResult::FORMAT_ANDROID) {
            throw new AttestationFailure('proof-format');
        }
        $key = openssl_pkey_get_public(
            "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($publicKey), 64, "\n") . "-----END PUBLIC KEY-----\n"
        );
        if ($key === false || openssl_verify($message, $proof, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new AttestationFailure('proof-signature');
        }
        return null;
    }
}
