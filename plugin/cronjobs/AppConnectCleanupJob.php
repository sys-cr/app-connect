<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use AppConnect\Attestation\AttestationFailure;
use AppConnect\Attestation\DatabaseChallengeStore;
use AppConnect\Attestation\RevocationStore;
use AppConnect\CatchUp;
use AppConnect\Devices\DeviceRetention;
use AppConnect\Devices\PendingAttestations;
use AppConnect\Devices\ReplacedTokens;
use AppConnect\Pairing\PairingService;
use AppConnect\RateLimit\DatabaseCounterStore;
use AppConnect\Runtime;
use AppConnect\Translation;
use AppConnect\Usage\ErrorLog;
use AppConnect\Usage\UsageRetention;
use AppConnect\Usage\UsageStore;
use AppConnect\WebLogin\DatabaseTicketStore;
use AppConnect\WebLogin\WebLoginService;

/**
 * Daily cleanup of app-connect: pairing codes a day after they expired,
 * web-login tickets a day after they were issued, and device rows a month
 * after their refresh token expired (removed devices and devices that were
 * never used again), and the days of the request statistics after their
 * configured number. It also fetches the configured institution logo again,
 * so the plugin's copy follows a picture that changed at its address and a
 * copy whose address was removed is deleted. While app attestation is on it
 * fetches Google's revocation list of Android attestation keys and drops
 * used challenges and attestations no device took. First it catches up on
 * changes made while the plugin was not loaded ({@see CatchUp}). Registered by migration 003;
 * the cron runner loads this file on its own, hence the explicit bootstrap.
 */
class AppConnectCleanupJob extends CronJob
{
    public static function getName()
    {
        return Translation::text('app-connect: Aufräumen');
    }

    public static function getDescription()
    {
        return Translation::text(
            'Löscht abgelaufene Kopplungscodes, Web-Anmeldelinks, Gerätezeilen und Statistiktage der App-Anbindung '
            . 'nach Ablauf ihrer Aufbewahrungsfrist, lädt das Logo der Hochschule neu und, wenn der App-Nachweis '
            . 'eingeschaltet ist, die Sperrliste von Google.'
        );
    }

    public function execute($last_result, $parameters = [])
    {
        // The cron worker runs on; another process may have changed the table.
        Runtime::forgetSettings();
        $info = PluginManager::getInstance()->getPluginInfo('AppConnect');
        $caughtUp = (new CatchUp(Runtime::settings(), (bool) ($info['enabled'] ?? false)))->run();
        (new PairingService())->purge();
        (new WebLoginService(new DatabaseTicketStore()))->purge();
        DatabaseCounterStore::purge(time());
        $removed = (new DeviceRetention())->purge(time());
        (new ReplacedTokens())->purge(time());
        (new DatabaseChallengeStore())->purge(time());
        (new PendingAttestations())->purge(time());
        $revocations = self::refreshRevocationList();
        $retention = UsageRetention::configured();
        $today = new DateTimeImmutable('today');
        $statistics = (new UsageStore())->purge($retention, $today);
        $errors = (new ErrorLog())->purge($retention, $today);
        $logo = Runtime::logo()->refresh(Runtime::configuredLogoUrl());
        $logoState = match (true) {
            $logo === null => 'no logo',
            $logo->problem === null => 'logo fetched',
            default => 'logo refresh failed: ' . $logo->problem,
        };
        return sprintf(
            '%d changes made without the plugin caught up on, %d device rows removed, %d statistics rows removed, %d error rows removed, %s, %s',
            $caughtUp,
            $removed,
            $statistics,
            $errors,
            $logoState,
            $revocations
        );
    }

    /**
     * Fetches Google's revocation list of Android attestation keys while
     * app attestation is on; says how old the list is.
     */
    private static function refreshRevocationList(): string
    {
        $settings = Runtime::settings();
        if ($settings->attestationMode() === 'off') {
            return 'attestation off';
        }
        $store = new RevocationStore($settings);
        try {
            $store->save(Runtime::revocationFetch()->fetch(time()));
            return 'revocation list fetched';
        } catch (AttestationFailure $failure) {
            $age = $store->load()?->ageDays(time());
            return 'revocation list not fetched (' . $failure->getMessage() . '), '
                . ($age === null ? 'none stored' : 'stored one is ' . $age . ' days old');
        }
    }
}
