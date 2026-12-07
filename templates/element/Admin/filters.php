<?php
/**
 * Filters shown above some generic lists.
 *
 * @var \App\View\AppView $this
 * @var string $tableAlias
 */
use App\Model\Table\LookupsTable;

$filters = match ($tableAlias ?? '') {
    'Verbs' => ['domain', ['cognitive' => __('Cognitive'), 'affective' => __('Affective'), 'psychomotor' => __('Psychomotor')]],
    'Lookups' => ['type', LookupsTable::typeOptions()],
    default => null,
};
if ($filters === null) {
    return;
}
[$param, $options] = $filters;
$current = $this->getRequest()->getQuery($param);
?>
<ul class="nav nav-pills mb-3">
    <li class="nav-item"><?= $this->Html->link(__('All'), ['action' => 'index'], ['class' => 'nav-link' . (!$current ? ' active' : '')]) ?></li>
    <?php foreach ($options as $value => $label) : ?>
        <li class="nav-item"><?= $this->Html->link($label, ['action' => 'index', '?' => [$param => $value]], ['class' => 'nav-link' . ($current === $value ? ' active' : '')]) ?></li>
    <?php endforeach; ?>
</ul>
