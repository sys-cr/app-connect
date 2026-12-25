<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/** The calendar key when the app asks for it several times at once. */
final class CalendarKeyTest extends E2ETestCase
{
    private const ROUTE = 'jsonapi.php/v1/app-connect/me/ical-key';

    protected function setUp(): void
    {
        self::helper('reset-limits');
    }

    protected function tearDown(): void
    {
        self::helper('reset-limits');
        self::helper('end-devices', self::AUTOR);
    }

    public function testRequestsAtTheSameTimeAgreeOnOneKey(): void
    {
        $bearer = ['Authorization: Bearer ' . self::pair(self::AUTOR)['access_token']];
        self::assertSame(204, self::request('DELETE', self::url(self::ROUTE), null, $bearer)->status);

        $keys = [];
        foreach (self::atOnce(self::url(self::ROUTE), $bearer, 4) as [$status, $body]) {
            self::assertSame(200, $status, $body);
            $keys[] = (string) (json_decode($body, true)['data']['key'] ?? '');
        }

        self::assertCount(1, array_unique($keys), 'one key for all: ' . implode(', ', $keys));
        self::assertSame($keys[0], self::helper('ical-key', self::AUTOR)['key']);
    }

    /**
     * Sends $count GET requests to $url in parallel.
     *
     * @param list<string> $headers
     * @return list<array{0: int, 1: string}> status and body of each
     */
    private static function atOnce(string $url, array $headers, int $count): array
    {
        $multi = curl_multi_init();
        $handles = [];
        for ($i = 0; $i < $count; $i++) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers]);
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running > 0 && $status === CURLM_OK);
        $answers = [];
        foreach ($handles as $handle) {
            $answers[] = [(int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), (string) curl_multi_getcontent($handle)];
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);
        return $answers;
    }
}
