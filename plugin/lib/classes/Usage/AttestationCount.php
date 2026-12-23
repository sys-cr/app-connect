<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Usage;

use AppConnect\AfterResponse;
use AppConnect\Attestation\AttestationResult;

/**
 * Counts app attestations in the request statistics, anonymously: one row
 * per check point, result and kind of chain, with the platform; Android's
 * verified boot state as a row of its own. No person, no device, no key.
 * The rows sit under {@see self::PREFIX} beside the routes and have a table
 * of their own on the statistics page.
 */
final class AttestationCount
{
    public const PREFIX = '/app-connect/attestation/';
    public const METHOD = 'CHECK';

    /**
     * The labels of one check: the result row and, for Android, the boot state row.
     *
     * @return list<string>
     */
    public static function labels(string $point, AttestationResult $result): array
    {
        $labels = [self::PREFIX . $point . '/' . $result->result . '/' . $result->chain];
        if ($result->bootState !== null) {
            $labels[] = self::PREFIX . 'boot/' . $result->bootState;
        }
        return $labels;
    }

    /** @return \Closure(string, AttestationResult, bool): void counts after the response, unless counting is off */
    public static function recorder(): \Closure
    {
        return static function (string $point, AttestationResult $result, bool $refused): void {
            if (UsageRetention::configured() === 0) {
                return;
            }
            $day = date('Y-m-d');
            $platform = $result->platform() === 'unknown' ? '' : $result->platform();
            $status = $refused ? 400 : 200;
            foreach (self::labels($point, $result) as $label) {
                AfterResponse::run(static function () use ($day, $label, $status, $platform): void {
                    try {
                        (new UsageStore())->record($day, self::METHOD, $label, $status, $platform);
                    } catch (\Throwable $exception) {
                        error_log('app-connect: attestation not counted (' . get_class($exception) . ')');
                    }
                });
            }
        };
    }
}
