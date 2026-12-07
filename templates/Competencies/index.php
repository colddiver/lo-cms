<?php
/**
 * The competency hierarchy, or search results.
 *
 * @var \App\View\AppView $this
 * @var bool $aiBranch
 * @var list<\App\Model\Entity\Competency> $nodes
 * @var array<int, int> $depths
 * @var bool $retired
 * @var string $query
 * @var list<array{node: \App\Model\Entity\Competency, path: list<\App\Model\Entity\Competency>}>|null $matches
 */
use App\Model\Table\CompetenciesTable;

$this->assign('title', __('Competency hierarchy'));
$manage = $this->Access->canManageCompetencies();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0"><?= h(__('Competency hierarchy')) ?> <?= $this->Ui->helpLink('competency-hierarchy') ?></h1>
    <?php if ($manage) : ?>
        <div class="d-flex gap-2">
            <?php if ($aiBranch) : ?>
                <?= $this->Html->link('<i class="bi bi-stars" aria-hidden="true"></i> ' . h(__('Draft a branch with AI')), ['action' => 'draftBranch'], ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
            <?php endif; ?>
            <?= $this->Html->link('<i class="bi bi-upload" aria-hidden="true"></i> ' . h(__('Import')), ['action' => 'import'], ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
            <?= $this->Html->link('<i class="bi bi-plus-lg" aria-hidden="true"></i> ' . h(__('Add a competency area')), ['action' => 'add'], ['class' => 'btn btn-primary', 'escape' => false]) ?>
        </div>
    <?php endif; ?>
</div>

<form method="get" class="row g-2 align-items-end mb-4" role="search">
    <div class="col-md-6">
        <label for="q" class="form-label"><?= h(__('Search the hierarchy')) ?></label>
        <input type="search" id="q" name="q" value="<?= h($query) ?>" class="form-control">
    </div>
    <div class="col-auto form-check ms-2 mb-2">
        <input type="checkbox" class="form-check-input" id="retired" name="retired" value="1" <?= $retired ? 'checked' : '' ?>>
        <label class="form-check-label" for="retired"><?= h(__('Show retired competencies')) ?></label>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-outline-secondary"><?= h(__('Search')) ?></button></div>
</form>

<?php if ($matches !== null) : ?>
    <h2 class="h5"><?= h(__n('{0} competency matches', '{0} competencies match', count($matches), count($matches))) ?></h2>
    <ul class="list-unstyled">
        <?php foreach ($matches as $match) : ?>
            <li class="mb-2">
                <?php if ($match['path']) : ?>
                    <div class="small text-body-secondary"><?= implode(' › ', array_map(fn($n) => h($n->text), $match['path'])) ?></div>
                <?php endif; ?>
                <?= $this->Competency->level($match['node']->level) ?> <?= $this->Competency->link($match['node']) ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <p><?= $this->Html->link(__('The whole hierarchy'), ['action' => 'index']) ?></p>
<?php elseif (!$nodes) : ?>
    <p class="text-body-secondary"><?= h(__('The hierarchy is empty.')) ?>
        <?php if ($manage) : ?><?= h(__('Add a competency area, or import a hierarchy.')) ?><?php endif; ?>
    </p>
<?php else : ?>
    <ul class="list-unstyled competency-tree">
        <?php foreach ($nodes as $node) : ?>
            <li class="d-flex align-items-start gap-2 py-1 border-bottom" style="padding-left: <?= 1.5 * ($depths[$node->id] ?? 0) ?>rem">
                <span class="flex-grow-1">
                    <?php if ($node->level !== CompetenciesTable::SUB) : ?><?= $this->Competency->level($node->level) ?><?php endif; ?>
                    <?= $this->Competency->link($node) ?>
                </span>
                <?php if ($manage) : ?>
                    <span class="text-nowrap">
                        <?php if ($node->level !== CompetenciesTable::SUB) : ?>
                            <?= $this->Html->link('<i class="bi bi-plus" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Add under {0}', $node->text)) . '</span>', ['action' => 'add', '?' => ['parent' => $node->id]], ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false, 'title' => __('Add under this competency')]) ?>
                        <?php endif; ?>
                        <?= $this->Form->postButton('<i class="bi bi-arrow-up" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Move up')) . '</span>', ['action' => 'move', $node->id, 'up'], ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Move up'), 'form' => ['class' => 'd-inline']]) ?>
                        <?= $this->Form->postButton('<i class="bi bi-arrow-down" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Move down')) . '</span>', ['action' => 'move', $node->id, 'down'], ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Move down'), 'form' => ['class' => 'd-inline']]) ?>
                    </span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
