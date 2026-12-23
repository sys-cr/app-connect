<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Mail;

use AppConnect\Runtime;
use AppConnect\Translation;
use Throwable;

/**
 * Mail sent when a connection of the app ends because a refresh token it
 * had already used up was presented again: a sign that someone else holds
 * a copy. Sent after the response ({@see \AppConnect\AfterResponse}).
 */
final class ConnectionEndedMail
{
    /** Sends the mail; a failure is logged and changes nothing else. */
    public static function send(string $userId, string $deviceName, int $time): void
    {
        try {
            $user = \User::find($userId);
            if ($user === null || trim((string) $user->email) === '') {
                return;
            }
            setTempLanguage($userId);
            try {
                $texts = self::texts($deviceName, $time, Runtime::canonicalBaseUrl() . '/plugins.php/appconnect/connect');
            } finally {
                restoreLanguage();
            }
            \StudipMail::sendMessage((string) $user->email, $texts['subject'], $texts['body']);
        } catch (Throwable $exception) {
            error_log('app-connect: connection ended mail not sent (' . get_class($exception) . ')');
        }
    }

    /**
     * Subject and body in the current language; separate so the wording can
     * be tested.
     *
     * @return array{subject: string, body: string}
     */
    public static function texts(string $deviceName, int $time, string $profileUrl): array
    {
        return [
            'subject' => Translation::text('Verbindung der App beendet'),
            'body' => sprintf(
                Translation::text(
                    "Die Verbindung eines Geräts mit Ihrem Konto wurde beendet, weil ein schon verbrauchter Zugangsschlüssel erneut verwendet wurde. Das kann bedeuten, dass jemand eine Kopie davon hat.\n\n"
                    . "Gerät: %1\$s\n"
                    . "Zeitpunkt: %2\$s\n\n"
                    . "Verbinden Sie die App neu, wenn Sie sie weiter nutzen möchten. Waren Sie das nicht? Dann ändern Sie Ihr Passwort. Ihre verbundenen Geräte sehen Sie auf dieser Seite:\n"
                    . "%3\$s\n"
                ),
                $deviceName,
                date(Translation::text('d.m.Y, H:i T'), $time),
                $profileUrl
            ),
        ];
    }

    private function __construct()
    {
    }
}
