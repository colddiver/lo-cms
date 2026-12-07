<?php
/**
 * One node of the hierarchy: its path, what is under it, where it is used.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Competency $competency
 * @var list<\App\Model\Entity\Competency> $path
 * @var iterable<\App\Model\Entity\CompetencyTableItem> $usedIn
 * @var list<\App\Model\Entity\Document> $learningObjects
 * @var list<\App\Model\Entity\Document> $references
 * @var bool $inUse
 * @var int $revisionCount
 */
use App\Model\Table\CompetenciesTable;

$this->assign('title', $competency->text);
$manage = $this->Access->canManageCompetencies();
$levels = CompetenciesTable::levelOptions();
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Competency hierarchy'), ['action' => 'index']) ?></li>
        <?php foreach ($path as $ancestor) : ?>
            <li class="breadcrumb-item"><?= $this->Html->link($ancestor->text, ['action' => 'view', $ancestor->id]) ?></li>
        <?php endforeach; ?>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <div class="mb-1"><?= $this->Competency->level($competency->level) ?>
            <?php if (!$competency->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?>
        </div>
        <h1 class="h3 mb-0"><?= $this->Competency->text($competency) ?> <?= $this->Ui->helpLink('competency-hierarchy') ?></h1>
    </div>
    <?php if ($manage) : ?>
        <div class="d-flex flex-wrap gap-2">
            <?= $this->Html->link(__('Edit'), ['action' => 'edit', $competency->id], ['class' => 'btn btn-primary']) ?>
            <?php if (!$competency->isSub()) : ?>
                <?= $this->Html->link(__('Add {0}', mb_strtolower($levels[CompetenciesTable::childLevel($competency->level)])), ['action' => 'add', '?' => ['parent' => $competency->id]], ['class' => 'btn btn-outline-secondary']) ?>
            <?php endif; ?>
            <?= $this->Form->postButton($competency->active ? __('Retire') : __('Bring back'), ['action' => 'retire', $competency->id], ['class' => 'btn btn-outline-secondary', 'confirm' => $competency->active ? __('Retire this competency? It stays wherever it is used, but is no longer offered.') : null]) ?>
        </div>
    <?php endif; ?>
</div>

<dl class="row">
    <dt class="col-sm-3"><?= h(__('Key')) ?></dt>
    <dd class="col-sm-9"><code><?= h($competency->key) ?></code></dd>
    <?php if ($competency->isSub() && $competency->verb) : ?>
        <dt class="col-sm-3"><?= h(__('Verb')) ?></dt>
        <dd class="col-sm-9">
            <?= $this->Ui->text($competency->verb, 'name') ?>
            <span class="text-body-secondary">(<?= h((string)$competency->verb->get('verb_domain')?->get('name')) ?>)</span>
            <div class="small text-body-secondary"><?= h((string)$competency->verb->get('definition')) ?></div>
        </dd>
    <?php endif; ?>
    <dt class="col-sm-3"><?= h(__('History')) ?></dt>
    <dd class="col-sm-9"><?= $this->Html->link(__n('{0} revision', '{0} revisions', $revisionCount, $revisionCount), ['action' => 'revisions', $competency->id]) ?></dd>
</dl>

<?php if (!$competency->isSub()) : ?>
    <h2 class="h5 mt-4"><?= h(__('Under this competency')) ?></h2>
    <?php if (empty($competency->child_competencies)) : ?>
        <p class="text-body-secondary"><?= h(__('Nothing yet.')) ?></p>
    <?php else : ?>
        <ul>
            <?php foreach ($competency->child_competencies as $child) : ?>
                <li><?= $this->Competency->link($child) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endif; ?>

<h2 class="h5 mt-4"><?= h(__('Referenced by')) ?></h2>
<?php $used = $usedIn instanceof \Countable ? count($usedIn) : iterator_count($usedIn); ?>
<?php if (!$used) : ?>
    <p class="text-body-secondary"><?= h(__('No competency table lists it.')) ?></p>
<?php else : ?>
    <ul>
        <?php foreach ($usedIn as $item) : ?>
            <li>
                <?= $this->Html->link((string)$item->get('competency_table')?->get('title'), ['controller' => 'CompetencyTables', 'action' => 'view', $item->competency_table_id]) ?>
                <?= $this->Competency->environment($item->get('performance_environment')) ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($learningObjects || $references) : ?>
    <ul>
        <?php foreach ($learningObjects as $object) : ?>
            <li><span class="text-body-secondary small"><?= h(__('Learning object')) ?>:</span>
                <?= $this->Html->link((string)$object->title, ['controller' => 'LearningObjects', 'action' => 'view', $object->id]) ?></li>
        <?php endforeach; ?>
        <?php foreach ($references as $reference) : ?>
            <li><span class="text-body-secondary small"><?= h(__('Reference')) ?>:</span>
                <?= $this->Html->link((string)$reference->title, ['controller' => 'References', 'action' => 'view', $reference->id]) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($manage && !$inUse) : ?>
    <?= $this->Form->postButton(__('Delete'), ['action' => 'delete', $competency->id], ['class' => 'btn btn-sm btn-outline-danger mt-3', 'confirm' => __('Delete this competency? Nothing uses it; its history is kept.')]) ?>
<?php endif; ?>
