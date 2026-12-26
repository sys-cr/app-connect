<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Attestation;


/**
 * What the genuine app looks like in an attestation. These values are no
 * secrets: they describe the app as Apple and Google sign it, and a copy
 * built from the same sources is signed differently.
 */
final class AppIdentity
{
    /**
     * SHA-256 of the Stud.App's App ID (team id and bundle id), lower-case
     * hex: the RP ID hash App Attest puts into the authenticator data.
     */
    public const IOS_RP_ID_HASH = 'b7f305dbc17aa3e28b2f5792c2a8844ba2a5eb2c98cf6855c30dac119012eb1d';
    public const ANDROID_PACKAGE = 'studapp.android';
    /**
     * SHA-256 digests of Google Play's app signing certificates for the
     * Stud.App, lower-case hex: the current key and the one before it, which
     * installed apps still carry after Play rotated the key. A key carries
     * every digest of its app's signing lineage, so one match is enough. The
     * upload key does not belong here: it never signs what devices install.
     */
    public const ANDROID_SIGNING_DIGESTS = [
        '31a6dcda08ef1788b13ab3185329b357d0edd1f4f59b53801fc14f9b6f2f5a7a',
        '5ff9230c3a687c1552a3ae834f05d90bebdb56e379fc8e293ff6b54eacc29d2f',
    ];

    /**
     * @param string $iosRpIdHash lower-case hex
     * @param list<string> $androidSigningDigests lower-case hex
     */
    public function __construct(
        public readonly string $iosRpIdHash,
        public readonly string $androidPackage,
        public readonly array $androidSigningDigests,
    ) {
    }

    public static function studApp(): self
    {
        return new self(self::IOS_RP_ID_HASH, self::ANDROID_PACKAGE, self::ANDROID_SIGNING_DIGESTS);
    }

    /** Whether authenticator data of App Attest names this app. */
    public function matchesRpIdHash(string $rpIdHash): bool
    {
        return hash_equals($this->iosRpIdHash, bin2hex($rpIdHash));
    }
}
