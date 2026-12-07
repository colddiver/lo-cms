<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\AuditLog> $logs
 * @var list<string> $sources
 */
$this->assign('title', __('Audit log'));
?>
<h1 class="h3 mb-3"><?= h(__('Audit log')) ?> <?= $this->Ui->helpLink('audit-log') ?></h1>
<?= $this->Form->create(null, ['type' => 'get', 'valueSources' => ['query'], 'class' => 'row g-2 align-items-end mb-3']) ?>
<div class="col-sm-4"><?= $this->Form->control('source', ['label' => __('Record type'), 'options' => array_combine($sources, $sources), 'empty' => __('(all)')]) ?></div>
<div class="col-sm-3"><?= $this->Form->control('foreign_key', ['label' => __('Record id')]) ?></div>
<div class="col-sm-3"><?= $this->Form->control('action', ['label' => __('Action'), 'options' => ['create' => __('created'), 'update' => __('updated'), 'delete' => __('deleted')], 'empty' => __('(all)')]) ?></div>
<div class="col-sm-2 mb-3"><?= $this->Form->button(__('Filter'), ['class' => 'btn btn-outline-primary w-100']) ?></div>
<?= $this->Form->end() ?>
<?= $this->element('audit_table', ['logs' => $logs]) ?>
<?= $this->element('pagination') ?>
