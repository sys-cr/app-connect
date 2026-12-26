<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\RateLimit;

/**
 * One set of fixed-window limits for {@see RateLimiter}: per key (a client
 * address or a person) and, where it makes sense, for the whole instance.
 */
final class Limits
{
    private function __construct(
        public readonly string $name,
        public readonly int $perAddress,
        public readonly int $perAddressWindow,
        /** Null: no overall limit. */
        public readonly ?int $global,
        public readonly ?int $globalWindow,
    ) {
    }

    /**
     * Failed pairing attempts: 100 per address in 10 minutes, 1000 per minute
     * overall. A pairing code has 130 bits, so guessing is hopeless anyway;
     * both limits only cap the load. Set low they would let one client block
     * pairing for many others: an address is often shared by a whole campus
     * network behind NAT, where a few expired codes at the start of term
     * add up quickly.
     */
    public static function pairingFailures(): self
    {
        return new self('pairing-failures', 100, 600, 1000, 60);
    }

    /**
     * Refused refreshes and code exchanges: 1000 per address in 10 minutes.
     * Every refresh token presented costs a key derivation, so the limit caps
     * what one client can make the server compute. When all connections end at
     * once, every app behind a campus address is refused once, hence the high
     * number. There is no overall limit: it would let one client stop the
     * refreshes of everybody.
     */
    public static function refusedTokenRequests(): self
    {
        return new self('refused-token-requests', 1000, 600, null, null);
    }

    /**
     * Revocation requests: 300 per address in 10 minutes, 1200 per minute
     * overall. Every request counts, because opening a refresh token costs
     * a key derivation whether or not the token turns out to be valid. The
     * overall limit protects the server from that cost; it is set well above
     * the sign-outs of a busy instance, so one client cannot make every
     * sign-out fail with 503.
     */
    public static function revocations(): self
    {
        return new self('revocations', 300, 600, 1200, 60);
    }

    /**
     * Attestation challenges: 300 per address in 10 minutes, 3000 per minute
     * overall. An app needs one per pairing, sign-in or added key; the
     * limits only keep the table of challenges small. As with pairing, a whole
     * campus network behind NAT often shares one address.
     */
    public static function attestationChallenges(): self
    {
        return new self('attestation-challenges', 300, 600, 3000, 60);
    }
}
