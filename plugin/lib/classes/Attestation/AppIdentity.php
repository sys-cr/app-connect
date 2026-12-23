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
    /** Apple team id and bundle id of the Stud.App. */
    public const IOS_APP_ID = 'A1B2C3D4E5.de.studapp.ios2';
    public const ANDROID_PACKAGE = 'studapp.android';
    /**
     * SHA-256 digests of the certificates the Stud.App for Android is
     * signed with, lower-case hex: Google Play's app signing key, and the
     * upload key that signs builds handed out for testing.
     */
    public const ANDROID_SIGNING_DIGESTS = [
        'b2f86a5967d0846c17ad54a63fb20bf029bd49b74ae9d256961d4503143addd8',
    ];

    /**
     * @param list<string> $androidSigningDigests lower-case hex
     */
    public function __construct(
        public readonly string $iosAppId,
        public readonly string $androidPackage,
        public readonly array $androidSigningDigests,
    ) {
    }

    public static function studApp(): self
    {
        return new self(self::IOS_APP_ID, self::ANDROID_PACKAGE, self::ANDROID_SIGNING_DIGESTS);
    }

    /** SHA-256 of the App ID, the RP ID hash App Attest puts into the authenticator data. */
    public function iosRpIdHash(): string
    {
        return hash('sha256', $this->iosAppId, true);
    }
}
