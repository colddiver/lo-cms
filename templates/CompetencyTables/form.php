<?php
/**
 * Add or edit a competency table: its details, and its rows picked from the hierarchy. Rows are
 * edited in the page and saved with the table, as one revision.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CompetencyTable $table
 * @var list<\App\Model\Entity\Competency> $nodes
 * @var array<int, \App\Model\Entity\Competency> $byId
 * @var array<int, string> $environmentOptions
 * @var array<int, string> $environmentCodes
 * @var array<string, array{codes: list<string>, message: string}> $guideline
 * @var array<int, string> $paths
 * @var array<string, string> $locales
 * @var string|null $lockHeldBy
 * @var bool $aiDrafting
 */
$heading = $table->isNew() ? __('New competency table') : __('Edit competency table');
$this->assign('title', $heading);
$formOptions = ['id' => 'table-form'];
if (!$table->isNew()) {
    $formOptions += [
        'data-lock-url' => $this->Url->build(['controller' => 'Locks', 'action' => 'renew']),
        'data-lock-source' => 'CompetencyTables',
        'data-lock-key' => $table->id,
    ];
}
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Competency tables'), ['action' => 'index']) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h($heading) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h($heading) ?> <?= $this->Ui->helpLink('competency-tables', 'editing') ?></h1>
<?php if (!empty($lockHeldBy)) : ?>
    <div class="alert alert-warning"><?= h(__('{0} is editing this record. You can read it, but your changes cannot be saved until they finish.', $lockHeldBy)) ?></div>
<?php endif; ?>
<div class="alert alert-warning" id="lock-status" hidden></div>

<?= $this->Form->create($table, $formOptions) ?>
<div class="row g-4">
    <div class="col-lg-6">
        <h2 class="h6 text-body-secondary"><?= h(__('Reference language')) ?></h2>
        <?= $this->Form->control('title', ['label' => __('Title')]) ?>
        <?= $this->Form->control('job', ['label' => __('Job or role')]) ?>
        <?= $this->Form->control('owner', ['label' => __('Owner'), 'help' => __('Who needs the job done: the client of the training.')]) ?>
        <?= $this->Form->control('description', ['label' => __('Description'), 'type' => 'textarea', 'rows' => 3]) ?>
        <?= $this->Form->control('reference_locale', ['label' => __('Reference language'), 'options' => $locales]) ?>
        <?= $this->Form->control('key', ['label' => __('Key'), 'required' => false, 'help' => __('Stable identifier. Leave blank to generate one.')]) ?>
    </div>
    <div class="col-lg-6">
        <h2 class="h6 text-body-secondary"><?= h(__('Translations')) ?></h2>
        <?= $this->Ui->translationControls($table, [
            'title' => ['label' => __('Title')],
            'job' => ['label' => __('Job or role')],
            'description' => ['label' => __('Description'), 'type' => 'textarea', 'rows' => 3],
        ]) ?>
    </div>
</div>

<h2 class="h5 mt-4"><?= h(__('Competencies for this job')) ?></h2>
<?php if ($aiDrafting) : ?>
    <div class="mb-3" id="table-draft" data-i18n="<?= h((string)json_encode([
        'working' => __('Drafting…'),
        'drafted' => __('{0} rows drafted. Check each one, then save.'),
        'missing' => __('Competencies the hierarchy lacks for this job:'),
        'failed' => __('The draft could not be made. Try again.'),
    ])) ?>">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-table-draft
            data-url="<?= h($this->Url->build(['action' => 'draftRows'])) ?>"
            data-confirm="<?= h(__('Replace the rows with the draft? (Nothing is saved until you save.)')) ?>">
            <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Draft the rows from the description')) ?>
        </button>
        <?= $this->Ui->helpLink('competency-tables', 'ai') ?>
        <div class="small mt-1" aria-live="polite" data-table-draft-result></div>
    </div>
<?php endif; ?>
<?= $this->element('competency_rows', [
    'name' => 'competency_table_items',
    'items' => $table->competency_table_items ?? [],
    'error' => (bool)$table->getError('competency_table_items'),
    'addTitle' => __('Add to the table'),
]) ?>

<?= $this->Form->hidden('ai_run_id', ['value' => '', 'id' => 'ai-run-id']) ?>
<?= $this->Form->hidden('id', ['value' => $table->isNew() ? '' : $table->id, 'id' => 'table-id']) ?>
<?= $this->Form->control('revision_comment', ['label' => __('Comment for the history (optional)'), 'required' => false, 'maxlength' => 500]) ?>
<div class="d-flex gap-2">
    <?= $this->Form->button(__('Save')) ?>
    <?= $this->Html->link(__('Cancel'), $table->isNew() ? ['action' => 'index'] : ['action' => 'view', $table->id], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<?= $this->Form->end() ?>
<?php if ($aiDrafting) : ?>
    <?= $this->Html->script('competency-table-draft', ['block' => true]) ?>
<?php endif; ?>
