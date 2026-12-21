<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Http;

/**
 * Which script of Stud.IP handles the request, and under which path the
 * core routes it.
 *
 * The web server and the core decode the address before they pick the script
 * and the route, so one route has many spellings in REQUEST_URI. An exception
 * from a rule must therefore never depend on that text: {@see runsJsonApi()}
 * looks only at the script the server runs. A rule itself may take the
 * decoded path as a second sign ({@see isJsonApi()}).
 */
final class RequestTarget
{
    public const JSONAPI = 'jsonapi.php';

    /** @param array<mixed> $server the server parameters of the request */
    public function __construct(private readonly array $server)
    {
    }

    public static function current(): self
    {
        return new self($_SERVER);
    }

    /** Whether the script the server runs is the core's JSON:API. */
    public function runsJsonApi(): bool
    {
        return basename(str_replace('\\', '/', $this->value('SCRIPT_FILENAME'))) === self::JSONAPI;
    }

    /**
     * Whether the request goes to the JSON:API: its script runs, or the
     * decoded path names it. For rules that restrict, where one sign too many
     * does no harm.
     */
    public function isJsonApi(): bool
    {
        return $this->runsJsonApi() || str_contains($this->path(), '/' . self::JSONAPI . '/');
    }

    /** The decoded path of the request, without query and repeated slashes; "" without one. */
    public function path(): string
    {
        $uri = $this->value('REQUEST_URI');
        // The absolute form "GET https://host/path" is allowed as well.
        $uri = (string) preg_replace('~^[a-z][a-z0-9+.\-]*://[^/?#]*~i', '', $uri);
        $path = rawurldecode((string) preg_replace('/[?#].*$/s', '', $uri));
        return (string) preg_replace('~/{2,}~', '/', $path);
    }

    private function value(string $key): string
    {
        return is_string($this->server[$key] ?? null) ? $this->server[$key] : '';
    }
}
