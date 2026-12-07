<?php
/**
 * A competency table, grouped by the hierarchy or as its ordered list.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CompetencyTable $table
 * @var list<array{item: \App\Model\Entity\CompetencyTableItem, competency: \App\Model\Entity\Competency, code: string, warning: string|null}> $rows
 * @var list<array{node: \App\Model\Entity\Competency, depth: int, rows: list<array<string, mixed>>}> $groups
 * @var string $mode
 * @var iterable<\App\Model\Entity\PerformanceEnvironment> $environments
 * @var int $revisionCount
 * @var bool $aiEnabled
 * @var list<\App\Model\Entity\Curriculum> $curricula
 */
$this->assign('title', (string)$table->title);
$manage = $this->Access->canManageCompetencies();
$signedIn = $this->Access->signedIn();
$warnings = count(array_filter(array_column($rows, 'warning')));
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Competency tables'), ['action' => 'index']) ?></li>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
    <div>
        <h1 class="h3 mb-1"><?= $this->Ui->text($table, 'title') ?> <?= $this->Ui->helpLink('competency-tables') ?>
            <?php if (!$table->active) : ?><span class="badge text-bg-secondary fs-6"><?= h(__('Retired')) ?></span><?php endif; ?>
        </h1>
        <?php if ($table->job) : ?><div class="text-body-secondary"><?= $this->Ui->text($table, 'job') ?></div><?php endif; ?>
    </div>
    <?php if ($manage) : ?>
        <div class="d-flex flex-wrap gap-2">
            <?= $this->Html->link(__('Edit'), ['action' => 'edit', $table->id], ['class' => 'btn btn-primary']) ?>
            <?= $this->Form->postButton($table->active ? __('Retire') : __('Bring back'), ['action' => 'retire', $table->id], ['class' => 'btn btn-outline-secondary']) ?>
        </div>
    <?php endif; ?>
</div>
<?php if ($table->description) : ?><p><?= nl2br($this->Ui->text($table, 'description')) ?></p><?php endif; ?>
<dl class="row small">
    <?php if ($table->owner) : ?>
        <dt class="col-sm-2"><?= h(__('Owner')) ?></dt><dd class="col-sm-10"><?= h($table->owner) ?></dd>
    <?php endif; ?>
    <?php if ($signedIn) : ?>
        <dt class="col-sm-2"><?= h(__('History')) ?></dt>
        <dd class="col-sm-10"><?= $this->Html->link(__n('{0} revision', '{0} revisions', $revisionCount, $revisionCount), ['action' => 'revisions', $table->id]) ?></dd>
    <?php endif; ?>
</dl>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div class="btn-group btn-group-sm" role="group" aria-label="<?= h(__('Display')) ?>">
        <?= $this->Html->link(__('Grouped'), ['action' => 'view', $table->id], ['class' => 'btn btn-outline-secondary' . ($mode === 'grouped' ? ' active' : '')] + ($mode === 'grouped' ? ['aria-current' => 'true'] : [])) ?>
        <?= $this->Html->link(__('In order'), ['action' => 'view', $table->id, '?' => ['view' => 'list']], ['class' => 'btn btn-outline-secondary' . ($mode === 'list' ? ' active' : '')] + ($mode === 'list' ? ['aria-current' => 'true'] : [])) ?>
    </div>
    <?php if ($manage && $warnings) : ?>
        <span class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <?= h(__n('{0} row differs from the environment guideline.', '{0} rows differ from the environment guideline.', $warnings, $warnings)) ?>
            <?= $this->Ui->helpLink('competency-tables', 'guideline') ?></span>
    <?php endif; ?>
</div>

<?php if (!$rows) : ?>
    <p class="text-body-secondary"><?= h(__('No competencies yet.')) ?></p>
<?php elseif ($mode === 'list') : ?>
    <table class="table table-sm align-middle">
        <thead><tr><th scope="col">#</th><th scope="col"><?= h(__('Competency')) ?></th><th scope="col"><?= h(__('Environment')) ?></th></tr></thead>
        <tbody>
            <?php foreach ($rows as $i => $row) : ?>
                <tr>
                    <td><?= $this->Number->format($i + 1) ?></td>
                    <td><?= $signedIn ? $this->Competency->link($row['competency']) : $this->Competency->text($row['competency']) ?>
                        <?php if ($manage) : ?><div><?= $this->Competency->warning($row['warning']) ?></div><?php endif; ?></td>
                    <td><?= $this->Competency->environment($row['item']->performance_environment) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else : ?>
    <ul class="list-unstyled competency-table-grouped">
        <?php foreach ($groups as $group) : ?>
            <li class="py-1 <?= $group['node']->isSub() ? '' : 'fw-semibold' ?>" style="padding-left: <?= 1.5 * $group['depth'] ?>rem">
                <?= $signedIn ? $this->Competency->link($group['node']) : $this->Competency->text($group['node']) ?>
                <?php foreach ($group['rows'] as $row) : ?>
                    <?= $this->Competency->environment($row['item']->performance_environment) ?>
                    <?php if ($manage) : ?><?= $this->Competency->warning($row['warning']) ?><?php endif; ?>
                <?php endforeach; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($manage && $rows && $aiEnabled) : ?>
    <div class="mt-3">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="environment-check"
            data-url="<?= h($this->Url->build(['action' => 'checkEnvironments', $table->id])) ?>"
            data-busy="<?= h(__('Checking…')) ?>" data-fine="<?= h(__('Every environment fits.')) ?>"
            data-row="<?= h(__('Row {0}')) ?>" data-suggested="<?= h(__('Suggested: {0}')) ?>">
            <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Check the environments')) ?>
        </button>
        <div id="environment-result" class="mt-2" aria-live="polite"></div>
        <?= $this->Form->create(null, ['id' => 'csrf-holder', 'class' => 'd-none']) ?><?= $this->Form->end() ?>
    </div>
    <?= $this->Html->script('competency-table-check', ['block' => true]) ?>
<?php endif; ?>

<?php if ($curricula) : ?>
    <section class="mt-4" id="curricula">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Curricula leading to this table')) ?> <?= $this->Ui->helpLink('curricula-and-coverage', 'coverage') ?></h2>
        <ul>
            <?php foreach ($curricula as $curriculum) : ?>
                <li><?= $this->Html->link((string)$curriculum->title, ['controller' => 'Curricula', 'action' => 'view', $curriculum->id, '#' => 'coverage']) ?>
                    <?php if (!$curriculum->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<details class="mt-4">
    <summary class="small text-body-secondary"><?= h(__('Performance environments')) ?></summary>
    <dl class="row small mt-2">
        <?php foreach ($environments as $environment) : ?>
            <dt class="col-sm-1"><?= h((string)$environment->get('code')) ?></dt>
            <dd class="col-sm-11"><?= $this->Ui->text($environment, 'name') ?>. <?= h((string)$environment->get('definition')) ?></dd>
        <?php endforeach; ?>
    </dl>
</details>
