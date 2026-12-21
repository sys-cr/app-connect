<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Routes;

use AppConnect\Usage\Classification;
use AppConnect\Usage\ErrorContext;
use AppConnect\Usage\ErrorLog;
use Psr\Http\Message\ResponseInterface as Response;

/**
 * JSON:API error documents with an application-specific error code. Every
 * error the plugin returns goes through here, so this is also where the error
 * is noted for the anonymous statistics ({@see ErrorContext}). An error worth
 * looking at ({@see Classification}) gets a random reference in the error's
 * `id`, which the app can show so the operator finds the row in the log. An
 * error that will not be logged gets none: a correct rejection, or any error
 * while the log is off or full ({@see ErrorLog::referenceFor()}).
 */
final class JsonErrors
{
    public static function write(Response $response, int $status, string $code, string $title): Response
    {
        $error = ['status' => (string) $status, 'code' => $code, 'title' => $title];
        $reference = '';
        if ($status >= 400) {
            if (Classification::isError($status, $code)) {
                $reference = ErrorLog::referenceFor($status, $code);
                $error = $reference === '' ? $error : ['id' => $reference] + $error;
            }
            ErrorContext::note($status, $code, $title, $reference);
        }
        return JsonResponse::write(
            $response,
            ['errors' => [$error]],
            $status,
            JsonResponse::JSON_API
        );
    }
}
