<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt
/**
 * @var ManageController $controller
 * @var int $retention days kept, 0 when counting is off
 * @var int $stored how many errors are stored in all
 * @var string $reference the reference searched for, "" for none
 * @var list<array{at: int, method: string, route: string, status: int, reason: string,
 *     platform: string, app_version: string, core_version: string, plugin_version: string,
 *     title: string, reference: string}> $entries
 */
$reasonLabel = static fn (string $reason): string => $reason === ''
    ? ''
    : (string) preg_replace('/^app-connect-/', '', $reason);
$platformLabel = static fn (string $platform): string => match ($platform) {
    'ios' => 'iOS',
    'android' => 'Android',
    default => $_('ohne Gerät'),
};
$versions = static function (array $row) use ($_): string {
    $parts = [];
    if ($row['app_version'] !== '') {
        $parts[] = sprintf($_('App %s'), $row['app_version']);
    }
    if ($row['core_version'] !== '') {
        $parts[] = sprintf($_('Stud.IP %s'), $row['core_version']);
    }
    if ($row['plugin_version'] !== '') {
        $parts[] = sprintf($_('Plugin %s'), $row['plugin_version']);
    }
    return implode(' · ', $parts);
};
?>
<? if ($retention === 0) : ?>
    <?= MessageBox::info($_('Die Zählung der App-Aufrufe ist ausgeschaltet (APP_CONNECT_STATISTICS_RETENTION_DAYS ist 0). Es wird nichts protokolliert.')) ?>
<? endif ?>

<section class="contentbox">
    <header><h2 style="<?= \AppConnect\ContentBox::HEADING_STYLE ?>"><?= $_('Fehler-Log') ?></h2></header>
    <section>
        <p>
            <?= htmlReady($_('Hier stehen die App-Aufrufe, die wahrscheinlich ein Problem sind: Serverfehler (5xx) des Kerns oder des Plugins und Aufrufe, die das Plugin wegen falscher Angaben der App abgelehnt hat. Korrekt abgelehnte Aufrufe (etwa ein ausgeschaltetes Feature) und sonstige 4xx der Kernrouten stehen nur in der Statistik, nicht hier.')) ?>
        </p>
        <p>
            <?= htmlReady($_('Gespeichert wird hier weder eine Person noch ein einzelnes Gerät noch ein Token. Über Zeitpunkt und Referenz lässt sich ein Eintrag aber den Protokollen des Webservers zuordnen. Die Referenz zeigt die App der nutzenden Person an; damit lässt sich eine gemeldete Störung hier wiederfinden.')) ?>
        </p>
        <p>
            <?= htmlReady(sprintf($_('Gleichartige Fehler (gleicher Status und Grund) stehen hier höchstens %u Mal je Stunde. Die Statistik zählt alle.'), \AppConnect\Usage\ErrorLog::PER_HOUR)) ?>
        </p>
        <? if ($retention > 0) : ?>
        <p>
            <?= htmlReady(sprintf($_('Gespeichert bleibt der Log %1$u Tage. Zurzeit sind %2$s Einträge gespeichert.'), $retention, \AppConnect\Usage\UsageReport::number($stored))) ?>
        </p>
        <? endif ?>
    </section>
</section>

<table class="default">
    <caption><?= $_('Abgelehnte und fehlgeschlagene Aufrufe') ?></caption>
    <thead>
        <tr>
            <th><?= $_('Zeitpunkt') ?></th>
            <th><?= $_('Methode') ?></th>
            <th><?= $_('Route') ?></th>
            <th><?= $_('Status') ?></th>
            <th><?= $_('Grund') ?></th>
            <th><?= $_('Ursache') ?></th>
            <th><?= $_('Plattform') ?></th>
            <th><?= $_('Versionen') ?></th>
            <th><?= $_('Referenz') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$entries) : ?>
        <tr><td colspan="9"><?= $reference === '' ? $_('Es sind keine Fehler protokolliert.') : $_('Zu dieser Referenz gibt es keinen Eintrag.') ?></td></tr>
    <? endif ?>
    <? foreach ($entries as $row) : ?>
        <tr>
            <td><?= htmlReady(date($_('d.m.Y H:i'), $row['at'])) ?></td>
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
            <td><?= htmlReady($row['title']) ?></td>
            <td><?= htmlReady($platformLabel($row['platform'])) ?></td>
            <td><?= htmlReady($versions($row)) ?></td>
            <td><?= $row['reference'] === '' ? '' : '<code>' . htmlReady($row['reference']) . '</code>' ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>
