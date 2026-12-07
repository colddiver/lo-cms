<?php
/**
 * Competencies picked from the hierarchy, each at a performance environment, in order: the rows
 * of a competency table, or what external training or a staffing process gives. Rows post
 * `<name>[<i>][competency_id]` and `<name>[<i>][performance_environment_id]`; webroot/js/
 * competency-table.js adds, moves and removes them and shows the environment guideline.
 *
 * @var \App\View\AppView $this
 * @var string $name Property, such as competency_table_items
 * @var iterable<\Cake\Datasource\EntityInterface> $items Rows with competency_id and performance_environment_id
 * @var bool $error Whether a row was refused
 * @var list<\App\Model\Entity\Competency> $nodes
 * @var array<int, \App\Model\Entity\Competency> $byId
 * @var array<int, string> $environmentOptions
 * @var array<int, string> $environmentCodes
 * @var array<string, array{codes: list<string>, message: string}> $guideline
 * @var array<int, string> $paths
 * @var string $addTitle Title of the picker's add buttons
 */
$items = array_values(is_array($items) ? $items : iterator_to_array($items));
$domainOf = fn($node) => (string)($node?->verb?->get('verb_domain')?->get('key') ?? '');
$row = function (int $i, ?\App\Model\Entity\Competency $node, $environmentId) use ($name, $environmentOptions, $paths, $domainOf): string {
    $prefix = $name . '[' . $i . ']';
    $options = '<option value="">' . h(__('Environment…')) . '</option>';
    foreach ($environmentOptions as $id => $label) {
        $options .= '<option value="' . h((string)$id) . '"' . ((string)$id === (string)$environmentId ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    return '<tr data-domain="' . h($domainOf($node)) . '">'
        . '<td class="row-pick"><input type="radio" name="current_row" class="form-check-input" aria-label="' . h(__('Add the next competency below this row')) . '"></td>'
        . '<td><input type="hidden" name="' . $prefix . '[competency_id]" value="' . h((string)$node?->id) . '" data-field="competency_id">'
        . '<div class="row-path small text-body-secondary">' . h($node ? ($paths[$node->id] ?? '') : '') . '</div>'
        . '<div class="row-text">' . h((string)$node?->text) . ($node && !$node->active ? ' <span class="badge text-bg-secondary">' . h(__('Retired')) . '</span>' : '') . '</div>'
        . '<div class="row-warning small text-warning-emphasis" aria-live="polite"></div>'
        . '<div class="row-note small text-body-secondary"></div></td>'
        . '<td><select name="' . $prefix . '[performance_environment_id]" class="form-select form-select-sm" data-field="performance_environment_id" aria-label="' . h(__('Environment')) . '">' . $options . '</select></td>'
        . '<td class="text-nowrap">'
        . '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="up" title="' . h(__('Move up')) . '"><i class="bi bi-arrow-up" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Move up')) . '</span></button> '
        . '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="down" title="' . h(__('Move down')) . '"><i class="bi bi-arrow-down" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Move down')) . '</span></button> '
        . '<button type="button" class="btn btn-sm btn-outline-danger" data-act="remove" title="' . h(__('Remove')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Remove')) . '</span></button>'
        . '</td></tr>';
};
?>
<?php if (!empty($error)) : ?>
    <div class="alert alert-danger"><?= h(__('Every row needs an environment.')) ?></div>
<?php endif; ?>
<div class="row g-4">
    <div class="col-lg-7">
        <p class="small text-body-secondary"><?= h(__('Pick competencies from the hierarchy. Select a row first to add the next one below it; otherwise it goes at the end.')) ?></p>
        <table class="table table-sm align-middle" id="rows" data-name="<?= h($name) ?>" data-guideline="<?= h((string)json_encode($guideline)) ?>" data-codes="<?= h((string)json_encode($environmentCodes)) ?>">
            <thead>
                <tr>
                    <th scope="col"><span class="visually-hidden"><?= h(__('Insert point')) ?></span></th>
                    <th scope="col"><?= h(__('Competency')) ?></th>
                    <th scope="col"><?= h(__('Environment')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= h(__('Actions')) ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $i => $item) : ?>
                    <?= $row($i, $byId[(int)$item->get('competency_id')] ?? null, $item->get('performance_environment_id')) ?>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p id="rows-empty" class="text-body-secondary" <?= $items ? 'hidden' : '' ?>><?= h(__('No competencies yet.')) ?></p>
        <input type="hidden" name="<?= h($name) ?>" value="" data-rows-blank <?= $items ? 'disabled' : '' ?>>
    </div>
    <div class="col-lg-5">
        <div class="border rounded p-2 picker">
            <label for="picker-search" class="form-label small fw-semibold"><?= h(__('The hierarchy')) ?></label>
            <input type="search" id="picker-search" class="form-control form-control-sm mb-2" placeholder="<?= h(__('Filter…')) ?>">
            <ul class="list-unstyled mb-0 picker-list" style="max-height: 28rem; overflow-y: auto">
                <?php foreach ($nodes as $node) : ?>
                    <?php if (!$node->active) {
                        continue;
                    } ?>
                    <li class="d-flex align-items-start gap-1 py-1 border-bottom" data-search="<?= h(mb_strtolower($paths[$node->id] . ' ' . $node->text)) ?>"
                        style="padding-left: <?= 0.9 * (count(array_filter(explode(' › ', $paths[$node->id])))) ?>rem">
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1" data-pick="<?= h((string)$node->id) ?>"
                            data-text="<?= h($node->text) ?>" data-path="<?= h($paths[$node->id]) ?>" data-domain="<?= h($domainOf($node)) ?>"
                            title="<?= h($addTitle) ?>"><i class="bi bi-plus" aria-hidden="true"></i><span class="visually-hidden"><?= h(__('Add {0}', $node->text)) ?></span></button>
                        <span class="small"><?= h($node->text) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<template id="row-template"><?= $row(0, null, null) ?></template>
<?= $this->Html->script('competency-table', ['block' => true]) ?>
