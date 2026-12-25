<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

/**
 * Sorts a counted request into a category, so the statistics tell apart a
 * real problem from a correct rejection. The category comes from the HTTP
 * status and, for the plugin's own routes, the machine-readable error code
 * the plugin returned ({@see \AppConnect\Routes\JsonErrors}); the core's
 * routes carry no such code, so there only the status speaks.
 *
 * - "ok": the request went through (below 400).
 * - "refused": a correct rejection the operator need not act on, such as a
 *   feature the operator switched off, a missing sign-in, a blocked account,
 *   a normal token refresh (401) or the rate limit (429), an OAuth2 refusal
 *   of the token endpoint, or a sign-in that is registered already.
 * - "error": a likely problem worth looking at: any 5xx (the core or the
 *   plugin failed) and a plugin 4xx that means the app sent something wrong
 *   (a validation code), which points at an app bug.
 * - "unclear": a 4xx without a plugin code, typically from a core route; the
 *   operator judges it by the route, and it is not written to the error log.
 */
final class Classification
{
    public const OK = 'ok';
    public const REFUSED = 'refused';
    public const ERROR = 'error';
    public const UNCLEAR = 'unclear';

    /** Plugin error codes that stand for a correct rejection, not a problem. */
    public const REFUSED_CODES = [
        'app-connect-feature-off',
        'app-connect-disabled',
        'app-connect-access-blocked',
        'app-connect-access-privileged',
        'app-connect-sign-in-required',
        'app-connect-web-login-disabled',
        'app-connect-ical-key-disabled',
        'app-connect-no-logo',
        'app-connect-too-many-requests',
        'app-connect-wrong-client',
        'app-connect-token-required',
        'app-connect-already-registered',
        'app-connect-attestation-off',
        'app-connect-attestation-required',
    ];

    /** Prefix of the reasons the token endpoint notes for an OAuth2 error, such as "oauth-invalid-grant". */
    public const OAUTH_PREFIX = 'oauth-';

    /** The category of a request; $reason is the plugin error code or "" for none. */
    public static function of(int $status, string $reason): string
    {
        if ($status < 400) {
            return self::OK;
        }
        if ($status === 401 || $status === 429) {
            return self::REFUSED;
        }
        if ($status >= 500) {
            return self::ERROR;
        }
        if (in_array($reason, self::REFUSED_CODES, true) || str_starts_with($reason, self::OAUTH_PREFIX)) {
            return self::REFUSED;
        }
        return $reason !== '' ? self::ERROR : self::UNCLEAR;
    }

    /** Whether a request of this category belongs in the error log. */
    public static function isError(int $status, string $reason): bool
    {
        return self::of($status, $reason) === self::ERROR;
    }

    private function __construct()
    {
    }
}
