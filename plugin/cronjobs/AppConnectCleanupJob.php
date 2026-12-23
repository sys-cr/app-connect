<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use AppConnect\Devices\DeviceRetention;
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
 * copy whose address was removed is deleted. Registered by migration 003;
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
            . 'nach Ablauf ihrer Aufbewahrungsfrist und lädt das Logo der Hochschule neu.'
        );
    }

    public function execute($last_result, $parameters = [])
    {
        // The cron worker runs on; another process may have changed the table.
        Runtime::forgetSettings();
        (new PairingService())->purge();
        (new WebLoginService(new DatabaseTicketStore()))->purge();
        DatabaseCounterStore::purge(time());
        $removed = (new DeviceRetention())->purge(time());
        (new ReplacedTokens())->purge(time());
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
            '%d device rows removed, %d statistics rows removed, %d error rows removed, %s',
            $removed,
            $statistics,
            $errors,
            $logoState
        );
    }
}
