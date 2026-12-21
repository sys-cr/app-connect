<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Account\AccessRefusal;
use AppConnect\Account\AccountGate;
use AppConnect\Account\PrivilegedAccess;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * The rule all grants of the token endpoint share: whether an account may
 * hold tokens of the app, and how the refusal names its reason.
 */
final class AccountRefusal
{
    /**
     * Additional member of the OAuth2 error (RFC 6749 § 5.2 allows them) with
     * a code of {@see AccessRefusal}. Clients that do not know it see the
     * plain error.
     */
    public const MEMBER = 'app_connect_code';

    public static function mayHoldTokens(?\User $user): bool
    {
        return AccountGate::mayUseApp($user) && PrivilegedAccess::allows($user);
    }

    /**
     * Adds the reason to $error when $user is kept out of the app. Only call
     * it for someone who has presented a genuine token or code of the
     * account, so nobody else learns about the refusal.
     */
    public static function explain(OAuthServerException $error, ?\User $user): OAuthServerException
    {
        return self::withCode($error, AccessRefusal::codeFor($user));
    }

    public static function withCode(OAuthServerException $error, ?string $code): OAuthServerException
    {
        if ($code !== null) {
            $error->setPayload($error->getPayload() + [self::MEMBER => $code]);
        }
        return $error;
    }

    private function __construct()
    {
    }
}
