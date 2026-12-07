<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, int> $counts
 * @var iterable<\App\Model\Entity\AuditLog> $recent
 */
$this->assign('title', __('Administration'));
$cards = [
    ['Users', __('Users'), $counts['users'], 'bi-people'],
    ['Units', __('Units'), $counts['units'], 'bi-diagram-3'],
    ['Languages', __('Languages'), $counts['languages'], 'bi-translate'],
    ['Verbs', __('Verbs'), $counts['verbs'], 'bi-card-list'],
    ['PerformanceEnvironments', __('Performance environments'), $counts['environments'], 'bi-bullseye'],
    ['Lookups', __('Lists'), $counts['lookups'], 'bi-list-nested'],
    ['GlossaryTerms', __('Glossary'), $counts['glossary'], 'bi-book'],
];
?>
<h1 class="h3 mb-4"><?= h(__('Administration')) ?></h1>
<div class="row g-3 mb-4">
    <?php foreach ($cards as [$controller, $label, $count, $icon]) : ?>
        <div class="col-sm-6 col-lg-4">
            <a class="card h-100 text-decoration-none" href="<?= $this->Url->build(['controller' => $controller, 'action' => 'index']) ?>">
                <div class="card-body d-flex align-items-center gap-3">
                    <i class="bi <?= h($icon) ?> fs-2" aria-hidden="true"></i>
                    <div>
                        <div class="fw-semibold"><?= h($label) ?></div>
                        <div class="text-body-secondary"><?= $this->Number->format($count) ?></div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
    <div class="col-sm-6 col-lg-4">
        <a class="card h-100 text-decoration-none" href="<?= $this->Url->build(['controller' => 'Ai', 'action' => 'settings']) ?>">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-stars fs-2" aria-hidden="true"></i>
                <div class="fw-semibold"><?= h(__('AI assistance')) ?></div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-4">
        <a class="card h-100 text-decoration-none" href="<?= $this->Url->build(['controller' => 'Publications', 'action' => 'settings']) ?>">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-file-earmark-pdf fs-2" aria-hidden="true"></i>
                <div class="fw-semibold"><?= h(__('Publications')) ?></div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-4">
        <a class="card h-100 text-decoration-none" href="<?= $this->Url->build(['controller' => 'AuditLogs', 'action' => 'index']) ?>">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="bi bi-journal-text fs-2" aria-hidden="true"></i>
                <div class="fw-semibold"><?= h(__('Audit log')) ?></div>
            </div>
        </a>
    </div>
</div>
<h2 class="h5"><?= h(__('Recent changes')) ?></h2>
<?= $this->element('audit_table', ['logs' => $recent]) ?>
