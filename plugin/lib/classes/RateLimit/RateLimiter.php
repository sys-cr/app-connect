<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\RateLimit;

use AppConnect\Clock;
use InvalidArgumentException;

/**
 * Fixed-window limits per client address and for the whole instance.
 * Counters live in the database ({@see DatabaseCounterStore}) and go up
 * atomically, so concurrent requests are all counted.
 *
 * The counters hold no client addresses: an address is replaced by a keyed
 * HMAC with the installation's secret, shortened to 128 bits. Without the
 * secret the value cannot be traced back to an address, not even by trying
 * every IPv4 address.
 *
 * An IPv6 address counts by its /64 prefix: a single host usually holds a
 * whole /64 and could otherwise start a new counter with every address.
 */
final class RateLimiter
{
    private const PREFIX = 'app-connect/';

    public function __construct(
        private readonly CounterStore $store,
        private readonly Limits $limits,
        private readonly string $secret,
        private readonly ?\Closure $clock = null
    ) {
        if ($secret === '') {
            throw new InvalidArgumentException('The rate limiter needs a secret');
        }
    }

    /** Whether requests from $address are currently refused. */
    public function isBlocked(string $address): bool
    {
        return $this->store->read($this->addressKey($address)) >= $this->limits->perAddress
            || ($this->limits->global !== null && $this->store->read($this->globalKey()) >= $this->limits->global);
    }

    /** Counts one event from $address; each counter goes up in one atomic step. */
    public function record(string $address): void
    {
        $this->store->increment($this->addressKey($address), $this->limits->perAddressWindow);
        if ($this->limits->globalWindow !== null) {
            $this->store->increment($this->globalKey(), $this->limits->globalWindow);
        }
    }

    /** The counter key of $address (or of a person's id) in the current window. */
    public function addressKey(string $address): string
    {
        $window = intdiv(Clock::now($this->clock), $this->limits->perAddressWindow);
        $digest = substr(hash_hmac('sha256', self::subject($address), $this->secret), 0, 32);
        return self::PREFIX . $this->limits->name . '/' . $digest . '/' . $window;
    }

    /**
     * What one counter stands for: an IPv6 address becomes its /64 prefix,
     * an IPv4 address written as IPv6 (`::ffff:192.0.2.1`) the IPv4
     * address; anything else (an IPv4 address, a person's id) stays as it is.
     */
    public static function subject(string $address): string
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $address;
        }
        $bytes = (string) inet_pton($address);
        if (str_starts_with($bytes, str_repeat("\x00", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($bytes, 12));
        }
        return 'ipv6/64:' . bin2hex(substr($bytes, 0, 8));
    }

    private function globalKey(): string
    {
        return self::PREFIX . $this->limits->name . '/all/' . intdiv(Clock::now($this->clock), (int) $this->limits->globalWindow);
    }
}
