<?php
/**
 * Generic add / edit form, with translations side by side.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $entity
 * @var string $title
 * @var string $singular
 * @var string $tableAlias
 * @var bool $translatable
 * @var array<string, array<string, mixed>> $controls
 * @var array<string, array<string, mixed>> $translationControls
 * @var string|null $lockHeldBy
 */
$heading = $entity->isNew() ? __('New {0}', mb_strtolower($singular)) : __('Edit {0}', mb_strtolower($singular));
$this->assign('title', $heading);
$formOptions = [];
if (!$entity->isNew()) {
    $formOptions = [
        'data-lock-url' => $this->Url->build(['prefix' => false, 'controller' => 'Locks', 'action' => 'renew']),
        'data-lock-source' => $tableAlias,
        'data-lock-key' => $entity->get('id'),
    ];
}
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Administration'), ['controller' => 'Dashboard', 'action' => 'index']) ?></li>
        <li class="breadcrumb-item"><?= $this->Html->link($title, ['action' => 'index']) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h($heading) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h($heading) ?> <?= $this->Ui->helpLink(...$help) ?></h1>
<?php if (!empty($lockHeldBy)) : ?>
    <div class="alert alert-warning"><?= h(__('{0} is editing this record. You can read it, but your changes cannot be saved until they finish.', $lockHeldBy)) ?></div>
<?php endif; ?>
<div class="alert alert-warning" id="lock-status" hidden></div>
<?= $this->Form->create($entity, $formOptions) ?>
<div class="row g-4">
    <div class="<?= $translatable ? 'col-lg-6' : 'col-lg-8' ?>">
        <?php if ($translatable) : ?>
            <h2 class="h6 text-body-secondary"><?= h(__('Reference language')) ?></h2>
        <?php endif; ?>
        <?php foreach ($controls as $field => $options) : ?>
            <?= $this->Form->control($field, $options) ?>
        <?php endforeach; ?>
    </div>
    <?php if ($translatable) : ?>
        <div class="col-lg-6">
            <h2 class="h6 text-body-secondary"><?= h(__('Translations')) ?></h2>
            <?= $this->Ui->translationControls($entity, $translationControls) ?>
        </div>
    <?php endif; ?>
</div>
<div class="d-flex gap-2">
    <?= $this->Form->button(__('Save')) ?>
    <?= $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<?= $this->Form->end() ?>
