<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

/**
 * What the statistics call the kind of a request: the route pattern the
 * JSON:API matched, such as "/v1/courses/{id}/memberships", never the
 * concrete path with ids. Requests that matched no route count under an
 * empty label, so the number of rows stays bounded whatever the app sends.
 */
final class RouteLabel
{
    public const MAX_LENGTH = 191;

    private const JSONAPI = '/jsonapi.php/';
    private const OWN_ROUTES = '/jsonapi.php/v1/app-connect/';

    /** The label of a matched route pattern; empty when nothing matched. */
    public static function of(?string $pattern): string
    {
        $pattern = trim((string) $pattern);
        if ($pattern === '' || !str_starts_with($pattern, '/') || strlen($pattern) > self::MAX_LENGTH
            || preg_match('/[\x00-\x1F\x7F]/', $pattern) === 1) {
            return '';
        }
        return $pattern;
    }

    /** Whether the path of the request is one of the core's JSON:API. */
    public static function isJsonApi(string $path): bool
    {
        return str_contains($path, self::JSONAPI);
    }

    /** Whether the path is one of app-connect's own routes, which only the app calls. */
    public static function isOwnRoute(string $path): bool
    {
        return str_contains($path, self::OWN_ROUTES);
    }

    /** The method as counted: one of the HTTP methods the JSON:API knows, else "OTHER". */
    public static function method(mixed $method): string
    {
        $method = is_string($method) ? strtoupper($method) : '';
        return in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'], true) ? $method : 'OTHER';
    }

    private function __construct()
    {
    }
}
