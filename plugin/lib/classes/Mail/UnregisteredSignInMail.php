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
 * Mail sent when a browser sign-in of the app ends because no device was
 * registered for it within the lifetime of its first access token. The
 * Stud.App registers right after the sign-in, so this points to another
 * program using the person's sign-in. Sent once, when the refresh is
 * refused and the sign-in revoked, after the response
 * ({@see \AppConnect\AfterResponse}).
 */
final class UnregisteredSignInMail
{
    /** Sends the mail; a failure is logged and changes nothing else. */
    public static function send(string $userId, int $time): void
    {
        try {
            $user = \User::find($userId);
            if ($user === null || trim((string) $user->email) === '') {
                return;
            }
            setTempLanguage($userId);
            try {
                $texts = self::texts($time, Runtime::canonicalBaseUrl() . '/plugins.php/appconnect/connect');
            } finally {
                restoreLanguage();
            }
            \StudipMail::sendMessage((string) $user->email, $texts['subject'], $texts['body']);
        } catch (Throwable $exception) {
            error_log('app-connect: unregistered sign-in mail not sent (' . get_class($exception) . ')');
        }
    }

    /**
     * Subject and body in the current language; separate so the wording can
     * be tested.
     *
     * @return array{subject: string, body: string}
     */
    public static function texts(int $time, string $profileUrl): array
    {
        return [
            'subject' => Translation::text('Anmeldung der App beendet'),
            'body' => sprintf(
                Translation::text(
                    "Mit Ihrem Konto hat sich im Browser eine App angemeldet, ohne ein Gerät zu registrieren. Die Anmeldung wurde deshalb beendet.\n\n"
                    . "Zeitpunkt: %1\$s\n\n"
                    . "Die Stud.App registriert ihr Gerät immer gleich nach der Anmeldung. Waren Sie das nicht? Dann ändern Sie Ihr Passwort. Ihre verbundenen Geräte sehen Sie auf dieser Seite:\n"
                    . "%2\$s\n"
                ),
                date(Translation::text('d.m.Y, H:i T'), $time),
                $profileUrl
            ),
        ];
    }

    private function __construct()
    {
    }
}
