<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt
/**
 * @var ManageController $controller
 * @var int $retention days kept, 0 when counting is off
 * @var int $days the period shown
 * @var int $total
 * @var int $failed
 * @var list<array{method: string, route: string, calls: int, errors: int}> $routes
 * @var list<array{method: string, route: string, status: int, reason: string, calls: int}> $breakdown
 * @var list<array{status: int, calls: int}> $statuses
 * @var list<array{day: string, ios: int, android: int, other: int, total: int}> $day_rows
 * @var array{ios: int, android: int} $connected devices connected right now
 * @var array{ios: int, android: int} $newly devices newly paired in the period
 * @var bool $newly_incomplete the period is longer than every device row is kept
 * @var list<array{point: string, result: string, chain: string, platform: string, calls: int}> $attestations
 * @var string $attestation_mode off, observe or enforce
 * @var int|null $revocation_age days since Google's revocation list was fetched, null without one
 */
$number = static fn (int $value): string => \AppConnect\Usage\UsageReport::number($value);
$reasonLabel = static fn (string $reason): string => $reason === ''
    ? ''
    : (string) preg_replace('/^app-connect-/', '', $reason);
$categoryLabel = static function (int $status, string $reason) use ($_): string {
    return match (\AppConnect\Usage\Classification::of($status, $reason)) {
        \AppConnect\Usage\Classification::OK => $_('ok'),
        \AppConnect\Usage\Classification::REFUSED => $_('korrekt abgelehnt'),
        \AppConnect\Usage\Classification::ERROR => $_('Fehler'),
        default => $_('unklar'),
    };
};
?>
<? if ($retention === 0) : ?>
    <?= MessageBox::info($_('Die Zählung der App-Aufrufe ist ausgeschaltet (APP_CONNECT_STATISTICS_RETENTION_DAYS ist 0).')) ?>
<? endif ?>

<section class="contentbox">
    <header><h2 style="<?= \AppConnect\ContentBox::HEADING_STYLE ?>"><?= $_('Überblick') ?></h2></header>
    <section>
        <p>
            <?= htmlReady(sprintf(
                $_('Verbunden sind zurzeit %1$s Geräte mit iOS und %2$s mit Android.'),
                $number($connected['ios']),
                $number($connected['android'])
            )) ?>
        </p>
        <? if ($retention > 0) : ?>
        <p>
            <?= htmlReady(sprintf(
                $_('In den letzten %1$u Tagen neu gekoppelt: %2$s mit iOS und %3$s mit Android.'),
                $days,
                $number($newly['ios']),
                $number($newly['android'])
            )) ?>
            <? if ($newly_incomplete) : ?>
                <?= htmlReady($_('Geräte, die entfernt oder lange nicht genutzt wurden, können darin fehlen.')) ?>
            <? endif ?>
        </p>
        <p>
            <?= htmlReady(sprintf($_('Gezählt werden Aufrufe mit dem Zugangstoken der App und Aufrufe der eigenen Routen des Plugins, anonym: ohne Person und ohne einzelnes Gerät, nur mit der Plattform. Die Statistik bleibt %u Tage gespeichert.'), $retention)) ?>
        </p>
        <? endif ?>
    </section>
</section>

<table class="default">
    <caption><?= $_('Aufrufe nach Art') ?></caption>
    <thead>
        <tr>
            <th><?= $_('Methode') ?></th>
            <th><?= $_('Route') ?></th>
            <th style="text-align: right"><?= $_('Aufrufe') ?></th>
            <th style="text-align: right"><?= $_('davon mit Fehler') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$routes) : ?>
        <tr><td colspan="4"><?= $_('Im Zeitraum wurde nichts gezählt.') ?></td></tr>
    <? endif ?>
    <? foreach ($routes as $row) : ?>
        <tr>
            <td><?= htmlReady($row['method']) ?></td>
            <td>
                <? if ($row['route'] === '') : ?>
                    <?= $_('keine passende Route') ?>
                <? else : ?>
                    <code><?= htmlReady($row['route']) ?></code>
                <? endif ?>
            </td>
            <td style="text-align: right"><?= $number($row['calls']) ?></td>
            <td style="text-align: right"><?= $number($row['errors']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
    <? if ($routes) : ?>
    <tfoot>
        <tr>
            <th colspan="2"><?= $_('Summe') ?></th>
            <td style="text-align: right"><?= $number($total) ?></td>
            <td style="text-align: right"><?= $number($failed) ?></td>
        </tr>
    </tfoot>
    <? endif ?>
</table>

<table class="default">
    <caption><?= $_('Aufrufe nach Route, Status und Grund') ?></caption>
    <thead>
        <tr>
            <th><?= $_('Methode') ?></th>
            <th><?= $_('Route') ?></th>
            <th><?= $_('Status') ?></th>
            <th><?= $_('Grund') ?></th>
            <th><?= $_('Einordnung') ?></th>
            <th style="text-align: right"><?= $_('Aufrufe') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$breakdown) : ?>
        <tr><td colspan="6"><?= $_('Im Zeitraum wurde nichts gezählt.') ?></td></tr>
    <? endif ?>
    <? foreach ($breakdown as $row) : ?>
        <tr>
            <td><?= htmlReady($row['method']) ?></td>
            <td>
                <? if ($row['route'] === '') : ?>
                    <?= $_('keine passende Route') ?>
                <? else : ?>
                    <code><?= htmlReady($row['route']) ?></code>
                <? endif ?>
            </td>
            <td><?= $row['status'] === 0 ? $_('unbekannt') : (int) $row['status'] ?></td>
            <td><?= $row['reason'] === '' ? '' : '<code>' . htmlReady($reasonLabel($row['reason'])) . '</code>' ?></td>
            <td><?= htmlReady($categoryLabel($row['status'], $row['reason'])) ?></td>
            <td style="text-align: right"><?= $number($row['calls']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>

<? if ($attestation_mode !== 'off' || $attestations) : ?>
    <? if ($attestation_mode !== 'off' && ($revocation_age === null || $revocation_age > \AppConnect\Attestation\RevocationList::MAX_AGE_DAYS)) : ?>
        <?= MessageBox::warning($revocation_age === null
            ? $_('Die Sperrliste von Google für Android-Schlüssel wurde noch nicht geladen. Bis der Cronjob „app-connect: Aufräumen“ sie lädt, gelten Android-Geräte mit Werksschlüssel als nicht prüfbar (outdated).')
            : sprintf($_('Die Sperrliste von Google für Android-Schlüssel ist %u Tage alt. Android-Geräte mit Werksschlüssel gelten als nicht prüfbar (outdated), bis der Cronjob „app-connect: Aufräumen“ sie wieder lädt.'), $revocation_age)) ?>
    <? endif ?>
<table class="default">
    <caption>
        <?= $_('App-Nachweis') ?>
        (<?= htmlReady(sprintf($_('Betriebsart: %s'), $attestation_mode)) ?>)
    </caption>
    <thead>
        <tr>
            <th><?= $_('Prüfstelle') ?></th>
            <th><?= $_('Ergebnis') ?></th>
            <th><?= $_('Kette') ?></th>
            <th><?= $_('Plattform') ?></th>
            <th style="text-align: right"><?= $_('Anzahl') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$attestations) : ?>
        <tr><td colspan="5"><?= $_('Im Zeitraum wurde nichts gezählt.') ?></td></tr>
    <? endif ?>
    <? foreach ($attestations as $row) : ?>
        <tr>
            <td><code><?= htmlReady($row['point']) ?></code></td>
            <td><code><?= htmlReady($row['result']) ?></code></td>
            <td><?= $row['chain'] === '' ? '' : '<code>' . htmlReady($row['chain']) . '</code>' ?></td>
            <td><?= htmlReady($row['platform']) ?></td>
            <td style="text-align: right"><?= $number($row['calls']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>
<? endif ?>

<table class="default">
    <caption><?= $_('Aufrufe nach Status') ?></caption>
    <thead>
        <tr>
            <th><?= $_('Status') ?></th>
            <th style="text-align: right"><?= $_('Aufrufe') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$statuses) : ?>
        <tr><td colspan="2"><?= $_('Im Zeitraum wurde nichts gezählt.') ?></td></tr>
    <? endif ?>
    <? foreach ($statuses as $row) : ?>
        <tr>
            <td><?= $row['status'] === 0 ? $_('unbekannt') : (int) $row['status'] ?></td>
            <td style="text-align: right"><?= $number($row['calls']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>

<table class="default">
    <caption><?= $_('Aufrufe je Tag') ?></caption>
    <thead>
        <tr>
            <th><?= $_('Tag') ?></th>
            <th style="text-align: right">iOS</th>
            <th style="text-align: right">Android</th>
            <th style="text-align: right"><?= $_('ohne Gerät') ?></th>
            <th style="text-align: right"><?= $_('Gesamt') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$day_rows) : ?>
        <tr><td colspan="5"><?= $_('Im Zeitraum wurde nichts gezählt.') ?></td></tr>
    <? endif ?>
    <? foreach ($day_rows as $row) : ?>
        <tr>
            <td><?= htmlReady(\AppConnect\Format::date((int) strtotime($row['day']))) ?></td>
            <td style="text-align: right"><?= $number($row['ios']) ?></td>
            <td style="text-align: right"><?= $number($row['android']) ?></td>
            <td style="text-align: right"><?= $number($row['other']) ?></td>
            <td style="text-align: right"><?= $number($row['total']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>
