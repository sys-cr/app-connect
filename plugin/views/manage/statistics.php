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
 */
$number = static fn (int $value): string => number_format($value, 0, ',', '.');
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
            <th class="actions"><?= $_('Aufrufe') ?></th>
            <th class="actions"><?= $_('davon mit Fehler') ?></th>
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
            <td class="actions"><?= $number($row['calls']) ?></td>
            <td class="actions"><?= $number($row['errors']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
    <? if ($routes) : ?>
    <tfoot>
        <tr>
            <th colspan="2"><?= $_('Summe') ?></th>
            <td class="actions"><?= $number($total) ?></td>
            <td class="actions"><?= $number($failed) ?></td>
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
            <th class="actions"><?= $_('Aufrufe') ?></th>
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
            <td class="actions"><?= $number($row['calls']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>

<table class="default">
    <caption><?= $_('Aufrufe nach Status') ?></caption>
    <thead>
        <tr>
            <th><?= $_('Status') ?></th>
            <th class="actions"><?= $_('Aufrufe') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$statuses) : ?>
        <tr><td colspan="2"><?= $_('Im Zeitraum wurde nichts gezählt.') ?></td></tr>
    <? endif ?>
    <? foreach ($statuses as $row) : ?>
        <tr>
            <td><?= $row['status'] === 0 ? $_('unbekannt') : (int) $row['status'] ?></td>
            <td class="actions"><?= $number($row['calls']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>

<table class="default">
    <caption><?= $_('Aufrufe je Tag') ?></caption>
    <thead>
        <tr>
            <th><?= $_('Tag') ?></th>
            <th class="actions">iOS</th>
            <th class="actions">Android</th>
            <th class="actions"><?= $_('ohne Gerät') ?></th>
            <th class="actions"><?= $_('Gesamt') ?></th>
        </tr>
    </thead>
    <tbody>
    <? if (!$day_rows) : ?>
        <tr><td colspan="5"><?= $_('Im Zeitraum wurde nichts gezählt.') ?></td></tr>
    <? endif ?>
    <? foreach ($day_rows as $row) : ?>
        <tr>
            <td><?= htmlReady(\AppConnect\Format::date((int) strtotime($row['day']))) ?></td>
            <td class="actions"><?= $number($row['ios']) ?></td>
            <td class="actions"><?= $number($row['android']) ?></td>
            <td class="actions"><?= $number($row['other']) ?></td>
            <td class="actions"><?= $number($row['total']) ?></td>
        </tr>
    <? endforeach ?>
    </tbody>
</table>
