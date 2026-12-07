<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\CompetencyTable> $tables
 * @var array<int, int> $counts
 * @var bool $retired
 */
$this->assign('title', __('Competency tables'));
$manage = $this->Access->canManageCompetencies();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0"><?= h(__('Competency tables')) ?> <?= $this->Ui->helpLink('competency-tables') ?></h1>
    <?php if ($manage) : ?>
        <?= $this->Html->link('<i class="bi bi-plus-lg" aria-hidden="true"></i> ' . h(__('New competency table')), ['action' => 'add'], ['class' => 'btn btn-primary', 'escape' => false]) ?>
    <?php endif; ?>
</div>
<p class="text-body-secondary"><?= h(__('What each job or role requires: competencies from the hierarchy, each at the environment where the person must demonstrate it.')) ?></p>
<?php if ($retired) : ?>
    <p><?= $this->Html->link(__('Hide retired tables'), ['action' => 'index']) ?></p>
<?php else : ?>
    <p><?= $this->Html->link(__('Show retired tables'), ['action' => 'index', '?' => ['retired' => 1]]) ?></p>
<?php endif; ?>
<?php $any = false; ?>
<div class="list-group">
    <?php foreach ($tables as $table) : ?>
        <?php $any = true; ?>
        <a class="list-group-item list-group-item-action" href="<?= $this->Url->build(['action' => 'view', $table->id]) ?>">
            <div class="d-flex justify-content-between">
                <span class="fw-semibold"><?= $this->Ui->text($table, 'title') ?>
                    <?php if (!$table->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?>
                </span>
                <span class="text-body-secondary small"><?= h(__n('{0} competency', '{0} competencies', $counts[$table->id] ?? 0, $this->Number->format($counts[$table->id] ?? 0))) ?></span>
            </div>
            <?php if ($table->job) : ?><div class="small text-body-secondary"><?= h($table->job) ?></div><?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>
<?php if (!$any) : ?>
    <p class="text-body-secondary"><?= h(__('No competency tables yet.')) ?></p>
<?php endif; ?>
