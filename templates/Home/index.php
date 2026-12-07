<?php
/**
 * @var \App\View\AppView $this
 * @var bool $mayRead
 * @var array<string, int> $counts
 * @var list<array{type: string, controller: string, document: \App\Model\Entity\Document}> $recent
 * @var iterable<\App\Model\Entity\Unit> $units
 */
use App\Service\Search\CoursewareSearch;

$this->assign('title', __('Home'));
$names = CoursewareSearch::typeNames();
$plural = array_map(fn(array $n) => $n[1], $names);
$singular = array_map(fn(array $n) => $n[0], $names);
$controllers = CoursewareSearch::TYPES;
?>
<div class="py-3">
    <h1 class="display-6"><?= h(__('Competency-based learning objects')) ?></h1>
    <p class="lead text-body-secondary"><?= h(__('One competency hierarchy for the organization, a competency table for each job, and training material written once and reused wherever the same competency is needed.')) ?></p>
    <?php if ($mayRead) : ?>
        <form method="get" action="<?= $this->Url->build(['controller' => 'Search', 'action' => 'index']) ?>" class="d-flex gap-2" role="search" style="max-width: 36rem">
            <label for="home-search" class="visually-hidden"><?= h(__('Search')) ?></label>
            <input type="search" class="form-control" id="home-search" name="q" placeholder="<?= h(__('Search courses, learning objects and more')) ?>">
            <button type="submit" class="btn btn-primary"><?= h(__('Search')) ?></button>
        </form>
    <?php endif; ?>
</div>
<?php if ($mayRead) : ?>
    <div class="row g-3 mb-4">
        <?php foreach ($counts as $type => $count) : ?>
            <div class="col-6 col-md-4 col-xl">
                <a class="card h-100 text-decoration-none" href="<?= $this->Url->build(['controller' => $controllers[$type], 'action' => 'index']) ?>">
                    <div class="card-body">
                        <div class="fs-3 fw-semibold"><?= $this->Number->format($count) ?></div>
                        <div class="text-body-secondary"><?= h($plural[$type]) ?></div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="row g-4">
    <?php if ($recent) : ?>
        <section class="col-lg-8">
            <h2 class="h5 border-bottom pb-1"><?= h(__('Recently modified')) ?></h2>
            <div class="list-group">
                <?php foreach ($recent as $line) : ?>
                    <?php $document = $line['document']; ?>
                    <a class="list-group-item list-group-item-action d-flex flex-wrap justify-content-between gap-2" href="<?= $this->Url->build(['controller' => $line['controller'], 'action' => 'view', $document->id]) ?>">
                        <span><?php if ($document->get('code')) : ?><span class="font-monospace text-body-secondary me-1"><?= h((string)$document->get('code')) ?></span><?php endif; ?><?= $this->Ui->text($document, 'title') ?></span>
                        <span class="small text-body-secondary"><?= h($singular[$line['type']]) ?> · <?= h($this->Ui->dateTime($document->get('modified'))) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <section class="col-lg-4">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Units')) ?></h2>
        <ul class="list-group mb-4">
            <?php foreach ($units as $unit) : ?>
                <li class="list-group-item"><?= $mayRead ? $this->Html->link($unit->get('name'), ['controller' => 'Units', 'action' => 'view', $unit->get('key')]) : $this->Ui->text($unit, 'name') ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>
