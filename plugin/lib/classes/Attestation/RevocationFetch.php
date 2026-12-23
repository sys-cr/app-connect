<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;

use AppConnect\Logo\AddressGuard;
use AppConnect\Logo\HttpFetcher;
use AppConnect\Logo\LogoRejected;

/**
 * Fetches Google's revocation list of attestation certificates: one https
 * request to a fixed public address, no redirect, at most 2 MB, without any
 * data about persons or devices. Only a well-formed list is taken.
 */
final class RevocationFetch
{
    public const URL = 'https://android.googleapis.com/attestation/status';
    public const MAX_BYTES = 2 * 1024 * 1024;

    /**
     * @param \Closure(string): list<string> $resolve the IP addresses of a host name
     */
    public function __construct(private readonly HttpFetcher $fetcher, private readonly \Closure $resolve)
    {
    }

    /** @throws AttestationFailure when no list could be fetched */
    public function fetch(int $now): RevocationList
    {
        $host = (string) parse_url(self::URL, PHP_URL_HOST);
        $addresses = array_values(array_filter(($this->resolve)($host), [AddressGuard::class, 'isPublic']));
        if ($addresses === []) {
            throw new AttestationFailure('revocation-list-unresolved');
        }
        try {
            $reply = $this->fetcher->get(self::URL, $addresses[0], self::MAX_BYTES);
        } catch (LogoRejected) {
            throw new AttestationFailure('revocation-list-unreachable');
        }
        if ($reply->status !== 200 || $reply->truncated) {
            throw new AttestationFailure('revocation-list-status-' . $reply->status);
        }
        $list = RevocationList::fromJson($reply->body, $now);
        if ($list->count() === 0) {
            throw new AttestationFailure('revocation-list-empty');
        }
        return $list;
    }
}
