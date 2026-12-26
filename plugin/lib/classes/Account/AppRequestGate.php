<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Account;

use AppConnect\AfterResponse;
use AppConnect\Devices\ReplacedTokens;
use AppConnect\Devices\TokenLedger;
use AppConnect\Http\RequestTarget;
use AppConnect\OAuth2\AccessTokenClaims;
use AppConnect\Runtime;
use AppConnect\Usage\Classification;
use AppConnect\Usage\ErrorContext;
use AppConnect\Usage\ErrorLog;
use AppConnect\Usage\RouteLabel;
use AppConnect\Usage\UsageRetention;
use AppConnect\Usage\UsageStore;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Interfaces\RouteInterface;
use Slim\Routing\RouteContext;

/**
 * Looks at every JSON:API request before the core handles it. A request
 * counts as the app's when it carries a valid access token of the app
 * client, or when it goes to one of app-connect's own routes, which only the
 * app calls. For those requests:
 *
 * - a token of a person root has blocked for the app ({@see AppBlockList})
 *   is revoked and the request refused with 403. So blocking takes effect
 *   at once, also for a token the app got through the browser sign-in after
 *   the block, and for the core's routes, which the plugin does not answer
 *   itself. The refusal stands when the revocation fails;
 * - a token of an account that may not use the app any more (locked,
 *   expired, not activated, deleted, a role without app access;
 *   {@see AccountGate}) is refused with 401, so the app's refresh fails and
 *   it signs out;
 * - while the app connection is switched off, a token that is still valid is
 *   refused with 401;
 * - when these checks cannot be made, or the plugin cannot tell whose token
 *   it is, the request is refused with 503, so the app keeps its tokens and
 *   tries again later;
 * - a request let through shows that the app has its current tokens, so an
 *   older refresh token may no longer be repeated ({@see ReplacedTokens});
 * - the request is then counted after the response, anonymously, with
 *   the route pattern the JSON:API matched, the status it answered and the
 *   platform of the device ({@see UsageStore}).
 *
 * Requests of other clients and of the browser are neither counted nor
 * touched. A failure of the counting never breaks the request.
 */
final class AppRequestGate
{
    /** An account that may not use the app any more ({@see AccountGate}). */
    public const ACCOUNT_UNAVAILABLE = 'app-connect-account-unavailable';
    /** The checks could not be made; the app keeps its tokens and tries again. */
    public const CHECK_FAILED = 'app-connect-check-failed';
    /** Root switched the app connection off. */
    public const SWITCHED_OFF = 'app-connect-disabled';
    private const CHECK_FAILED_TITLE = 'App access could not be checked, try again later';

    public static function apply(): void
    {
        $target = RequestTarget::current();
        if (!$target->isJsonApi()) {
            return;
        }
        try {
            $claims = self::claims();
        } catch (\Throwable $exception) {
            if (self::jwt() !== null) {
                // The token may be the app's, so nobody may use it unchecked.
                error_log('app-connect: app access could not be checked: ' . $exception->getMessage());
                self::refuseAndExit(null, 503, self::CHECK_FAILED, self::CHECK_FAILED_TITLE);
            }
            return;
        }
        if ($claims === null && !RouteLabel::isOwnRoute($target->path())) {
            return;
        }
        if ($claims !== null && !Runtime::settings()->isConnected()) {
            // Switching off ends every token; this one was missed. The
            // plugin's own routes answer for themselves.
            if (!RouteLabel::isOwnRoute($target->path())) {
                self::refuseAndExit($claims, 401, self::SWITCHED_OFF, 'App connection is switched off');
            }
            return;
        }
        if ($claims !== null) {
            $refusal = self::refusal(
                static function () use ($claims): array {
                    $user = \User::find($claims->userId);
                    return [
                        AppBlockList::isBlocked($claims->userId),
                        self::roleAllowed($user),
                        AccountGate::mayUseApp($user),
                    ];
                },
                static fn () => (new TokenLedger())->revokeLineageStep($claims->tokenId)
            );
            if ($refusal !== null) {
                self::refuseAndExit($claims, ...$refusal);
            }
            self::claim($claims);
        }
        self::count($claims);
    }

    /**
     * The answer for a request with a token of the app client: null to let
     * it through, else status, code and title. $facts returns whether the
     * person is blocked, whether their role may use the app and whether the
     * account may use it at all; when it throws, nothing is known and the
     * request is refused for now. $revoke ends the token of a blocked
     * person; when it fails, the block still refuses the request.
     *
     * @param callable(): array{0: bool, 1: bool, 2: bool} $facts
     * @param callable(): mixed $revoke
     * @return array{0: int, 1: string, 2: string}|null
     */
    public static function refusal(callable $facts, callable $revoke): ?array
    {
        try {
            [$blocked, $roleAllowed, $accountUsable] = $facts();
        } catch (\Throwable $exception) {
            error_log('app-connect: app access could not be checked: ' . $exception->getMessage());
            return [503, self::CHECK_FAILED, self::CHECK_FAILED_TITLE];
        }
        if ($blocked) {
            try {
                $revoke();
            } catch (\Throwable $exception) {
                error_log('app-connect: token of a blocked person not revoked: ' . $exception->getMessage());
            }
            return [403, AccessRefusal::BLOCKED, 'App access is blocked for this account'];
        }
        if (!$roleAllowed) {
            return [403, AccessRefusal::PRIVILEGED, 'App access needs the operator to allow privileged accounts'];
        }
        if (!$accountUsable) {
            return [401, self::ACCOUNT_UNAVAILABLE, 'This account may not use the app'];
        }
        return null;
    }

    /**
     * Whether the role of $user may use the app. An account that no longer
     * exists has no role to refuse: it is refused as unavailable, so the app
     * learns that the account is gone.
     */
    public static function roleAllowed(?\User $user): bool
    {
        return $user === null || PrivilegedAccess::allows($user);
    }

    /** A failure leaves the repeat open a little longer and never disturbs the request. */
    private static function claim(AccessTokenClaims $claims): void
    {
        try {
            (new ReplacedTokens())->claimByAccessToken($claims->tokenId);
        } catch (\Throwable $exception) {
            error_log('app-connect: use of the current tokens not noted (' . get_class($exception) . ')');
        }
    }

    /** The claims of the request's access token, if it is one of the app client. */
    private static function claims(): ?AccessTokenClaims
    {
        $token = self::jwt();
        if ($token === null) {
            return null;
        }
        $clientId = (string) Runtime::settings()->clientId();
        $publicKey = $clientId !== '' ? self::publicKey() : null;
        return $publicKey !== null ? AccessTokenClaims::verify($token, $publicKey, $clientId) : null;
    }

    /** The request's access token as sent, null when it carries none. */
    private static function jwt(): ?string
    {
        $token = AccessTokenClaims::bearer(self::authorizationHeader());
        return $token !== null && AccessTokenClaims::looksLikeJwt($token) ? $token : null;
    }

    /**
     * The Authorization header. Under mod_php Apache passes it to PHP only
     * through getallheaders(), under FastCGI as HTTP_AUTHORIZATION or, after
     * a rewrite, REDIRECT_HTTP_AUTHORIZATION.
     */
    private static function authorizationHeader(): ?string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (is_string($_SERVER[$key] ?? null) && $_SERVER[$key] !== '') {
                return $_SERVER[$key];
            }
        }
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach (is_array($headers) ? $headers : [] as $name => $value) {
            if (is_string($name) && strcasecmp($name, 'Authorization') === 0 && is_string($value)) {
                return $value;
            }
        }
        return null;
    }

    /** The PEM of the core's public key for access tokens; null when it cannot be read. */
    private static function publicKey(): ?string
    {
        $file = preg_replace('~^file://~', '', (string) (new \Studip\OAuth2\Container())->get('public_key'));
        if (!is_string($file) || !is_readable($file)) {
            return null;
        }
        $key = file_get_contents($file);
        return is_string($key) && $key !== '' ? $key : null;
    }

    private static function count(?AccessTokenClaims $claims): void
    {
        try {
            $days = UsageRetention::configured();
            if ($days === 0) {
                return;
            }
            $platform = $claims !== null ? self::platform($claims->tokenId) : '';
        } catch (\Throwable $exception) {
            return;
        }
        $method = RouteLabel::method($_SERVER['REQUEST_METHOD'] ?? null);
        $appVersion = self::appVersion();
        $now = time();
        AfterResponse::run(static function () use ($method, $platform, $appVersion, $now): void {
            try {
                $code = http_response_code();
                $status = is_int($code) ? $code : 0;
                $route = RouteLabel::of(self::matchedPattern());
                $reason = ErrorContext::code();
                (new UsageStore())->record(date('Y-m-d', $now), $method, $route, $status, $platform, $reason);
                if (Classification::isError($status, $reason)) {
                    // The plugin's own errors got their reference with the
                    // answer; a core error gets one here. The marker in the
                    // server log lets the operator find the core's stack
                    // trace. Without a reference the log takes no more.
                    $reference = $reason !== '' ? ErrorContext::reference() : ErrorLog::referenceFor($status, '');
                    if ($reference === '') {
                        return;
                    }
                    error_log(ErrorLog::marker($reference, $status, $method, $route));
                    (new ErrorLog())->record(
                        $now,
                        $method,
                        $route,
                        $status,
                        $reason,
                        $platform,
                        $appVersion,
                        (string) ($GLOBALS['SOFTWARE_VERSION'] ?? ''),
                        Runtime::pluginVersion(),
                        ErrorContext::title(),
                        $reference
                    );
                }
            } catch (\Throwable $exception) {
                // Counting must never disturb the app.
            }
        });
    }

    /**
     * The app version the request announced in the X-App-Version header, a
     * plain string of at most 32 characters, "" when absent. It names the
     * build, not the device or the person.
     */
    private static function appVersion(): string
    {
        $value = $_SERVER['HTTP_X_APP_VERSION'] ?? null;
        if (!is_string($value)) {
            return '';
        }
        return mb_substr((string) preg_replace('/[^A-Za-z0-9.+_\- ]/', '', $value), 0, 32);
    }

    /** The platform of the device the token is bound to; "" without one. Nothing else of the device is kept. */
    private static function platform(string $accessTokenId): string
    {
        $platform = \DBManager::get()->fetchColumn(
            'SELECT `platform` FROM `app_connect_devices`
              WHERE `access_token_id` = ? AND `revoked_at` IS NULL ORDER BY `id` DESC LIMIT 1',
            [$accessTokenId]
        );
        return is_string($platform) ? $platform : '';
    }

    /** The route pattern Slim matched, read from the request the JSON:API keeps in its container. */
    private static function matchedPattern(): ?string
    {
        try {
            $container = app();
            $request = $container->has('request') ? $container->get('request') : null;
        } catch (\Throwable $exception) {
            return null;
        }
        if (!$request instanceof ServerRequestInterface) {
            return null;
        }
        $route = $request->getAttribute(RouteContext::ROUTE);
        return $route instanceof RouteInterface ? $route->getPattern() : null;
    }

    /** Answers with the refusal, counts it with its reason and ends the request before the core routes it. */
    private static function refuseAndExit(?AccessTokenClaims $claims, int $status, string $code, string $title): never
    {
        ErrorContext::note($status, $code, $title);
        self::count($claims);
        http_response_code($status);
        header('Content-Type: application/vnd.api+json');
        header('Cache-Control: no-store');
        if ($status === 503) {
            header('Retry-After: 60');
        }
        echo json_encode(['errors' => [[
            'status' => (string) $status,
            'code' => $code,
            'title' => $title,
        ]]]);
        exit;
    }

    private function __construct()
    {
    }
}
