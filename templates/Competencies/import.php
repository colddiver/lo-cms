<?php
/**
 * Import a hierarchy: check a file, then import it.
 *
 * @var \App\View\AppView $this
 * @var array{errors: list<string>, create: int, update: int, unchanged: int}|null $plan
 * @var string|null $pending
 */
$this->assign('title', __('Import competencies'));
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Competency hierarchy'), ['action' => 'index']) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h(__('Import competencies')) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h(__('Import competencies')) ?> <?= $this->Ui->helpLink('importing-a-hierarchy') ?></h1>
<p><?= h(__('A JSON or CSV file. Competencies are matched by key: existing ones are updated, new ones added; nothing is deleted. Check the file first.')) ?></p>

<?php if ($plan !== null) : ?>
    <?php if ($plan['errors']) : ?>
        <div class="alert alert-danger">
            <h2 class="h6"><?= h(__('The file cannot be imported')) ?></h2>
            <ul class="mb-0">
                <?php foreach ($plan['errors'] as $error) : ?><li><?= h($error) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php else : ?>
        <div class="alert alert-success">
            <p><?= h(__('{0} is ready: {1} competencies to add, {2} to update or leave as they are.', (string)$pending, $plan['create'], $plan['update'])) ?></p>
            <?= $this->Form->create(null) ?>
            <?= $this->Form->hidden('confirm', ['value' => 1]) ?>
            <?= $this->Form->button(__('Import')) ?>
            <?= $this->Form->end() ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?= $this->Form->create(null, ['type' => 'file']) ?>
<?= $this->Form->control('file', ['type' => 'file', 'label' => __('File'), 'accept' => '.json,.csv,application/json,text/csv']) ?>
<?= $this->Form->button(__('Check the file'), ['class' => 'btn btn-outline-primary']) ?>
<?= $this->Form->end() ?>
