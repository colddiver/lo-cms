<?php
/**
 * An ordered list of linked records, edited in the page: pick one to add it, move it, remove it.
 * Each row posts `<name>[<i>][<key>]`.
 *
 * @var \App\View\AppView $this
 * @var string $name Property, such as learning_object_references
 * @var string $key Linked record's key field, such as reference_document_id
 * @var string $label Label
 * @var array<int, string> $options Records that can be added
 * @var list<int> $order Chosen ids, in order
 * @var array<int, string> $chosen Labels of the chosen ids
 * @var string $empty Text when nothing is chosen
 */
$id = 'ordered-' . str_replace('_', '-', $name);
$button = fn(string $move, string $icon, string $label, string $class) => '<button type="button" class="btn btn-sm ' . $class . ' py-0" data-move="' . $move . '" title="' . h($label) . '">'
    . '<i class="bi ' . $icon . '" aria-hidden="true"></i><span class="visually-hidden">' . h($label) . '</span></button>';
$row = fn(int|string $value, string $text, string $inputName) => '<li class="list-group-item d-flex align-items-center gap-2" data-id="' . h((string)$value) . '">'
    . '<span class="me-auto" data-ordered-text>' . h($text) . '</span>'
    . '<input type="hidden" name="' . h($inputName) . '" value="' . h((string)$value) . '">'
    . $button('up', 'bi-arrow-up', __('Move up'), 'btn-outline-secondary')
    . $button('down', 'bi-arrow-down', __('Move down'), 'btn-outline-secondary')
    . $button('remove', 'bi-x-lg', __('Remove'), 'btn-outline-danger')
    . '</li>';
?>
<div class="mb-3" data-ordered="<?= h($name) ?>" data-key="<?= h($key) ?>">
    <label class="form-label" for="<?= h($id) ?>"><?= h($label) ?></label>
    <div class="input-group input-group-sm mb-2">
        <select class="form-select" id="<?= h($id) ?>" data-ordered-source>
            <option value=""><?= h(__('Choose…')) ?></option>
            <?php foreach ($options as $value => $text) : ?>
                <option value="<?= h((string)$value) ?>"><?= h($text) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-outline-primary" data-ordered-add><?= h(__('Add')) ?></button>
    </div>
    <ol class="list-group list-group-numbered small" data-ordered-items>
        <?php foreach ($order as $i => $value) : ?>
            <?= $row($value, $chosen[$value] ?? '#' . $value, "{$name}[{$i}][{$key}]") ?>
        <?php endforeach; ?>
    </ol>
    <p class="small text-body-secondary mb-0" data-ordered-empty <?= $order ? 'hidden' : '' ?>><?= h($empty) ?></p>
    <input type="hidden" name="<?= h($name) ?>" value="" data-ordered-blank <?= $order ? 'disabled' : '' ?>>
    <template data-ordered-template><?= $row('', '', '') ?></template>
</div>
