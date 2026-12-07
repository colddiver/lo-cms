<?php
/**
 * Add or edit a node. Sub-competencies get the reuse check (similar ones, as the author types and
 * before saving) and, when AI is connected, the statement check.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Competency $competency
 * @var \Cake\Datasource\EntityInterface|null $parent
 * @var string $level
 * @var list<\App\Model\Entity\Competency> $path
 * @var array<string, array<int, string>> $verbs
 * @var array<string, string> $locales
 * @var array<int, string> $parents
 * @var bool $aiEnabled
 * @var list<array{competency: \App\Model\Entity\Competency, score: float}>|null $similar
 * @var string|null $lockHeldBy
 */
use App\Model\Table\CompetenciesTable;

$levelName = CompetenciesTable::levelOptions()[$level];
$isSub = $level === CompetenciesTable::SUB;
$heading = $competency->isNew() ? __('New {0}', mb_strtolower($levelName)) : __('Edit {0}', mb_strtolower($levelName));
$this->assign('title', $heading);
$formOptions = ['id' => 'competency-form', 'data-similar-url' => $this->Url->build(['action' => 'similar'])];
if (!$competency->isNew()) {
    $formOptions += [
        'data-lock-url' => $this->Url->build(['controller' => 'Locks', 'action' => 'renew']),
        'data-lock-source' => 'Competencies',
        'data-lock-key' => $competency->id,
    ];
}
$translationControls = $isSub ? ['body' => ['label' => __('Body'), 'type' => 'textarea', 'rows' => 2]] : ['label' => ['label' => __('Label')]];
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Competency hierarchy'), ['action' => 'index']) ?></li>
        <?php foreach ($path as $ancestor) : ?>
            <li class="breadcrumb-item"><?= $this->Html->link($ancestor->text, ['action' => 'view', $ancestor->id]) ?></li>
        <?php endforeach; ?>
        <li class="breadcrumb-item active" aria-current="page"><?= h($heading) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h($heading) ?> <?= $this->Ui->helpLink($isSub ? 'writing-competency-statements' : 'competency-hierarchy') ?></h1>
<?php if (!empty($lockHeldBy)) : ?>
    <div class="alert alert-warning"><?= h(__('{0} is editing this record. You can read it, but your changes cannot be saved until they finish.', $lockHeldBy)) ?></div>
<?php endif; ?>
<div class="alert alert-warning" id="lock-status" hidden></div>

<?php if (!empty($similar)) : ?>
    <div class="alert alert-info">
        <h2 class="h6"><?= h(__('Similar sub-competencies already exist')) ?></h2>
        <p class="mb-2"><?= h(__('One competency, written once, used everywhere: if one of these says the same thing, use it instead.')) ?></p>
        <ul class="mb-0">
            <?php foreach ($similar as $hit) : ?>
                <li><?= $this->Competency->link($hit['competency']) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?= $this->Form->create($competency, $formOptions) ?>
<div class="row g-4">
    <div class="col-lg-6">
        <h2 class="h6 text-body-secondary"><?= h(__('Reference language')) ?></h2>
        <?php if (!$competency->isNew() && $parents) : ?>
            <?= $this->Form->control('parent_id', ['label' => __('Under'), 'options' => $parents]) ?>
        <?php endif; ?>
        <?php if ($isSub) : ?>
            <?= $this->Form->control('verb_id', ['label' => __('Verb'), 'options' => $verbs, 'empty' => true, 'id' => 'verb-id']) ?>
            <?= $this->Form->control('body', ['label' => __('Body'), 'type' => 'textarea', 'rows' => 2, 'id' => 'body', 'help' => __('What the person does, written to follow the verb: "the classes of fire".')]) ?>
            <div id="similar-live" class="alert alert-info small" hidden>
                <div class="fw-semibold mb-1"><?= h(__('Similar sub-competencies')) ?></div>
                <ul class="mb-0"></ul>
            </div>
            <?php if ($aiEnabled) : ?>
                <div class="mb-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="statement-check"
                        data-url="<?= h($this->Url->build(['action' => 'checkStatement'])) ?>"
                        data-parent="<?= h((string)$competency->parent_id) ?>" data-id="<?= h((string)$competency->id) ?>"
                        data-busy="<?= h(__('Checking…')) ?>" data-sound="<?= h(__('The statement looks sound.')) ?>"
                        data-apply="<?= h(__('Use this suggestion')) ?>">
                        <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Check the statement')) ?>
                    </button>
                    <div id="statement-result" class="mt-2" aria-live="polite"></div>
                </div>
            <?php endif; ?>
        <?php else : ?>
            <?= $this->Form->control('label', ['label' => __('Label')]) ?>
        <?php endif; ?>
        <?= $this->Form->control('reference_locale', ['label' => __('Reference language'), 'options' => $locales]) ?>
        <?= $this->Form->control('key', ['label' => __('Key'), 'required' => false, 'help' => __('Stable identifier used by imports. Leave blank to generate one.')]) ?>
    </div>
    <div class="col-lg-6">
        <h2 class="h6 text-body-secondary"><?= h(__('Translations')) ?></h2>
        <?= $this->Ui->translationControls($competency, $translationControls) ?>
    </div>
</div>
<?= $this->Form->control('revision_comment', ['label' => __('Comment for the history (optional)'), 'required' => false, 'maxlength' => 500]) ?>
<?php if (!empty($similar)) : ?>
    <?= $this->Form->hidden('reuse_reviewed', ['value' => 1]) ?>
<?php endif; ?>
<div class="d-flex gap-2">
    <?= $this->Form->button(!empty($similar) ? __('Create it anyway') : __('Save')) ?>
    <?= $this->Html->link(__('Cancel'), $competency->isNew() ? ['action' => 'index'] : ['action' => 'view', $competency->id], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<?= $this->Form->end() ?>
<?= $this->Html->script('competencies', ['block' => true]) ?>
