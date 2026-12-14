<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt
/**
 * @var ManageController $controller
 * @var list<array{user_id: string, blocked_by: string, blocked_at: int}> $entries
 * @var string $search the core's person search
 */
?>
<form method="post" action="<?= $controller->link_for('manage/block') ?>" class="default">
    <?= CSRFProtection::tokenTag() ?>
    <fieldset>
        <legend><?= $_('Person für die App sperren') ?></legend>
        <p>
            <?= $_('Die Person kann die App nicht mehr verbinden und nutzen. Ihre verbundenen Geräte werden sofort getrennt. Stud.IP im Browser bleibt nutzbar.') ?>
        </p>
        <label>
            <?= $_('Person') ?>
            <?= $search ?>
        </label>
    </fieldset>
    <footer>
        <?= Studip\Button::create($_('Sperren'), 'block', [
            'data-confirm' => $_('Alle Geräte dieser Person werden getrennt, und sie kann die App nicht mehr nutzen, bis Sie die Sperre aufheben. Stud.IP im Browser bleibt nutzbar. Fortfahren?'),
        ]) ?>
    </footer>
</form>

<form method="post">
    <?= CSRFProtection::tokenTag() ?>
    <table class="default">
        <caption><?= $_('Gesperrte Personen') ?></caption>
        <thead>
            <tr>
                <th><?= $_('Person') ?></th>
                <th><?= $_('Gesperrt am') ?></th>
                <th><?= $_('Gesperrt von') ?></th>
                <th class="actions"><?= $_('Aktionen') ?></th>
            </tr>
        </thead>
        <tbody>
        <? if (!$entries) : ?>
            <tr><td colspan="4"><?= $_('Niemand ist für die App gesperrt.') ?></td></tr>
        <? endif ?>
        <? foreach ($entries as $entry) : ?>
            <? $person = User::find($entry['user_id']) ?>
            <? $by = $entry['blocked_by'] !== '' ? User::find($entry['blocked_by']) : null ?>
            <tr>
                <td>
                    <? if ($person) : ?>
                        <a href="<?= URLHelper::getLink('dispatch.php/profile', ['username' => $person->username]) ?>">
                            <?= htmlReady($person->getFullName()) ?>
                        </a>
                        (<?= htmlReady($person->username) ?>)
                    <? else : ?>
                        <?= $_('unbekannt') ?>
                    <? endif ?>
                </td>
                <td><?= htmlReady(\AppConnect\Format::dateTime($entry['blocked_at'])) ?></td>
                <td><?= $by ? htmlReady($by->getFullName()) : $_('unbekannt') ?></td>
                <td class="actions">
                    <?= ActionMenu::get()->setContext($person ? $person->getFullName() : $entry['user_id'])->addButton(
                        'unblock',
                        $_('Sperre aufheben'),
                        Icon::create('lock-unlocked'),
                        [
                            'formaction' => $controller->link_for('manage/unblock/' . $entry['user_id']),
                            'data-confirm' => $_('Die Person kann die App danach wieder verbinden. Fortfahren?'),
                        ]
                    ) ?>
                </td>
            </tr>
        <? endforeach ?>
        </tbody>
    </table>
</form>
