<?php
/**
 * A unit's home.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Unit $unit
 * @var array<string, int> $counts
 * @var list<array{type: string, controller: string, document: \App\Model\Entity\Document}> $recent
 * @var list<\App\Model\Entity\User> $authors
 */
use App\Service\Search\CoursewareSearch;

$this->assign('title', (string)$unit->get('name'));
$names = CoursewareSearch::typeNames();
$plural = array_map(fn(array $n) => $n[1], $names);
$singular = array_map(fn(array $n) => $n[0], $names);
$controllers = CoursewareSearch::TYPES;
?>
<div class="small text-body-secondary text-uppercase"><?= h(__('Unit')) ?></div>
<h1 class="h3 mb-3"><?= $this->Ui->text($unit, 'name') ?> <?= $this->Ui->helpLink('searching', 'units') ?></h1>
<div class="row g-3 mb-4" id="unit-counts">
    <?php foreach ($counts as $type => $count) : ?>
        <div class="col-6 col-md-4 col-xl">
            <a class="card h-100 text-decoration-none" href="<?= $this->Url->build(['controller' => $controllers[$type], 'action' => 'index', '?' => ['unit' => $unit->get('id')]]) ?>">
                <div class="card-body">
                    <div class="fs-3 fw-semibold"><?= $this->Number->format($count) ?></div>
                    <div class="text-body-secondary"><?= h($plural[$type]) ?></div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>
<div class="row g-4">
    <section class="col-lg-8">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Recently modified')) ?></h2>
        <?php if (!$recent) : ?>
            <p class="text-body-secondary"><?= h(__('Nothing here yet.')) ?></p>
        <?php else : ?>
            <div class="list-group" id="unit-recent">
                <?php foreach ($recent as $line) : ?>
                    <?php $document = $line['document']; ?>
                    <a class="list-group-item list-group-item-action" href="<?= $this->Url->build(['controller' => $line['controller'], 'action' => 'view', $document->id]) ?>">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <span class="fw-semibold"><?php if ($document->get('code')) : ?><span class="font-monospace text-body-secondary me-1"><?= h((string)$document->get('code')) ?></span><?php endif; ?><?= $this->Ui->text($document, 'title') ?>
                                <?php if (!$document->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?></span>
                            <span class="badge text-bg-light border align-self-start"><?= h($singular[$line['type']]) ?></span>
                        </div>
                        <div class="small text-body-secondary"><?= h($this->Ui->dateTime($document->get('modified'))) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php if ($authors) : ?>
        <section class="col-lg-4">
            <h2 class="h5 border-bottom pb-1"><?= h(__('Authors')) ?></h2>
            <p class="small text-body-secondary"><?= h(__('The instructors of this unit write and edit its courseware.')) ?></p>
            <ul class="list-unstyled" id="unit-authors">
                <?php foreach ($authors as $author) : ?>
                    <?php $name = trim(($author->get('first_name') ?? '') . ' ' . ($author->get('last_name') ?? '')); ?>
                    <li><i class="bi bi-person" aria-hidden="true"></i> <?= h($name !== '' ? $name : (string)$author->get('username')) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
