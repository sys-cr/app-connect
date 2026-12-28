<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\Http\RequestTarget;

/**
 * Keeps the app client away from the core's token endpoint: no code
 * exchange, no refresh, no other grant.
 *
 * Only the plugin's token endpoint checks the app attestation and the rules
 * who may use the app, and only there a device is bound to the lineage of
 * its tokens. A code exchange at the core endpoint would hand out tokens
 * past both; a refresh there would break the lineage, so removing the device
 * could miss the new tokens. The apps never use the core endpoint (the
 * discovery names the plugin's); whoever does acts outside the app.
 *
 * The plugin is a system plugin: the core loads it in its session middleware
 * before the controller of `dispatch.php/api/oauth2/token` runs, so the
 * refusal comes first. The core can run a request without the plugin, for
 * example in a session with plugins switched off. There the secret of the app
 * client keeps the endpoint closed ({@see AppClientRepository}); this class
 * gives the clearer answer.
 *
 * The plugin's endpoint is a route of the JSON:API, so a token request of the
 * app client in any other script is refused, whatever the address looks
 * like: no page of Stud.IP takes a `grant_type`.
 */
final class CoreTokenGuard
{
    /**
     * Whether the request is a token request of the app client outside the
     * JSON:API.
     *
     * @param list<mixed> $clientIds the client id from the body and from HTTP Basic
     */
    public static function refuses(
        string $method,
        bool $jsonApi,
        ?string $grantType,
        array $clientIds,
        ?string $appClientId
    ): bool {
        if ($appClientId === null || $grantType === null || $jsonApi || strtoupper($method) !== 'POST') {
            return false;
        }
        foreach ($clientIds as $clientId) {
            // A list is no client id; the core may still find a client by it.
            if (is_array($clientId) || ClientId::names($clientId, $appClientId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the request described by the server and form parameters is a
     * token request of the app client outside the JSON:API: any
     * `grant_type`. The client counts as named wherever league/oauth2-server
     * would find it: `client_id` in the body, or the user of HTTP Basic,
     * which PHP passes as PHP_AUTH_USER under mod_php and only as the raw
     * header under FastCGI.
     *
     * @param array<mixed> $server
     * @param array<mixed> $post
     * @param \Closure(): ?string $appClientId looked up only for a token request outside the JSON:API
     */
    public static function check(array $server, array $post, \Closure $appClientId): bool
    {
        $grantType = $post['grant_type'] ?? null;
        if (!is_string($grantType) || (new RequestTarget($server))->runsJsonApi()) {
            return false;
        }
        return self::refuses(
            is_string($server['REQUEST_METHOD'] ?? null) ? $server['REQUEST_METHOD'] : '',
            false,
            $grantType,
            [
                $post['client_id'] ?? null,
                is_string($server['PHP_AUTH_USER'] ?? null) ? $server['PHP_AUTH_USER'] : null,
                self::basicUser($server['HTTP_AUTHORIZATION'] ?? null),
                self::basicUser($server['REDIRECT_HTTP_AUTHORIZATION'] ?? null),
            ],
            $appClientId()
        );
    }

    /**
     * The user of an `Authorization: Basic` header, split as
     * league/oauth2-server splits it; null for anything else. Like there,
     * characters outside the Base64 alphabet are skipped. The scheme is
     * matched case-insensitively, which refuses at least what league accepts.
     */
    public static function basicUser(mixed $header): ?string
    {
        if (!is_string($header) || preg_match('/^Basic\s+(.+)$/is', $header, $match) !== 1) {
            return null;
        }
        $decoded = (string) base64_decode($match[1]);
        if (!str_contains($decoded, ':')) {
            return null;
        }
        return explode(':', $decoded, 2)[0];
    }

    /**
     * Answers like an OAuth2 error and ends the request when {@see check()}
     * holds for the current request.
     *
     * @param \Closure(): ?string $appClientId
     */
    public static function apply(\Closure $appClientId): void
    {
        if (self::check($_SERVER, $_POST, $appClientId)) {
            self::respondAndExit();
        }
    }

    private static function respondAndExit(): never
    {
        http_response_code(400);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode([
            'error' => 'invalid_grant',
            'error_description' => 'This client gets its tokens at the app-connect token endpoint.',
        ]);
        exit;
    }

    private function __construct()
    {
    }
}
