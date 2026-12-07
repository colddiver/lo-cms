<?php
/**
 * List of one courseware type: references, learning objects, learning activities or exams.
 *
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\Document> $documents
 * @var array<int, string> $unitOptions
 * @var bool $restricted
 * @var bool $canCreate
 * @var bool $retired
 * @var string $search
 * @var int $unit
 * @var string $plural
 * @var string $singular
 * @var string $helpSlug
 * @var string $type
 */
$this->assign('title', $plural);
$any = false;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0"><?= h($plural) ?> <?= $this->Ui->helpLink($helpSlug) ?></h1>
    <?php if ($canCreate) : ?>
        <?= $this->Html->link('<i class="bi bi-plus-lg" aria-hidden="true"></i> ' . h(__('New: {0}', mb_strtolower($singular))), ['action' => 'add'], ['class' => 'btn btn-primary', 'escape' => false]) ?>
    <?php endif; ?>
</div>
<?php if ($restricted) : ?>
    <p class="text-body-secondary"><?= h(__('Only instructors of a unit see these documents, and only for their units.')) ?></p>
<?php endif; ?>
<form method="get" class="row g-2 align-items-end mb-3" role="search">
    <div class="col-md-5">
        <label for="q" class="form-label small"><?= h(__('Search titles')) ?></label>
        <input type="search" class="form-control" id="q" name="q" value="<?= h($search) ?>">
    </div>
    <div class="col-md-3">
        <label for="unit" class="form-label small"><?= h(__('Unit')) ?></label>
        <select class="form-select" id="unit" name="unit">
            <option value=""><?= h(__('All units')) ?></option>
            <?php foreach ($unitOptions as $id => $name) : ?>
                <option value="<?= h((string)$id) ?>" <?= $unit === $id ? 'selected' : '' ?>><?= h($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2 form-check ms-2 mb-2">
        <input type="checkbox" class="form-check-input" id="retired" name="retired" value="1" <?= $retired ? 'checked' : '' ?>>
        <label class="form-check-label small" for="retired"><?= h(__('Include retired')) ?></label>
    </div>
    <div class="col-md-auto">
        <button type="submit" class="btn btn-outline-secondary"><?= h(__('Search')) ?></button>
    </div>
</form>
<div class="list-group mb-3">
    <?php foreach ($documents as $document) : ?>
        <?php $any = true; ?>
        <a class="list-group-item list-group-item-action" href="<?= $this->Url->build(['action' => 'view', $document->id]) ?>">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <span class="fw-semibold"><?php if ($document->get('code')) : ?><span class="font-monospace text-body-secondary me-1"><?= h((string)$document->get('code')) ?></span><?php endif; ?><?= $this->Ui->text($document, 'title') ?>
                    <?php if (!$document->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?>
                    <?= $this->Content->statusBadge($document->translation_status) ?>
                </span>
                <span class="small text-body-secondary"><?= h(implode(', ', array_map(fn($u) => (string)$u->get('name'), $document->units ?? []))) ?></span>
            </div>
            <?php if ($document->get('competency')) : ?>
                <div class="small text-body-secondary"><?= h((string)$document->get('competency')->text) ?></div>
            <?php elseif ($document->get('competency_table')) : ?>
                <div class="small text-body-secondary"><?= h(__('Leads to: {0}', (string)$document->get('competency_table')->get('title'))) ?></div>
            <?php elseif ($document->get('provider')) : ?>
                <div class="small text-body-secondary"><?= h((string)$document->get('provider')) ?></div>
            <?php elseif ($document->get('performance_environment') || $document->get('delivery_minutes')) : ?>
                <div class="small text-body-secondary">
                    <?= h((string)$document->get('performance_environment')?->get('code')) ?>
                    <?= $document->get('delivery_minutes') ? '· ' . h($this->Ui->duration((int)$document->get('delivery_minutes'))) : '' ?>
                </div>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>
<?php if (!$any) : ?>
    <p class="text-body-secondary"><?= h($search !== '' ? __('Nothing matches.') : __('Nothing here yet.')) ?></p>
<?php endif; ?>
<?= $this->element('pagination') ?>
