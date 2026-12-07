<?php
/**
 * Search across courseware, with facets.
 *
 * @var \App\View\AppView $this
 * @var string $words
 * @var array<string, list<string>> $chosen
 * @var bool $searched
 * @var list<array<string, mixed>> $results
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var array<string, array<string, int>> $facets
 * @var array<string, array<string, string>> $labels
 */
use App\Model\Table\CompetenciesTable;
use App\Service\Search\CoursewareSearch;

$this->assign('title', __('Search'));
$facetNames = [
    'type' => __('Document type'),
    'unit' => __('Unit'),
    'strategy' => __('Learning strategy'),
    CompetenciesTable::AREA => __('Competency area'),
    CompetenciesTable::GENERAL => __('General competency'),
    CompetenciesTable::SPECIFIC => __('Specific competency'),
    CompetenciesTable::SUB => __('Sub-competency'),
];
$singular = array_map(fn(array $n) => $n[0], CoursewareSearch::typeNames());
$query = function (array $chosen, array $extra = []) use ($words): array {
    return array_filter(['q' => $words] + $chosen + $extra, fn($v) => $v !== '' && $v !== []);
};
$toggle = function (string $facet, string $value) use ($chosen, $query): array {
    $values = $chosen[$facet] ?? [];
    $values = in_array($value, $values, true) ? array_values(array_diff($values, [$value])) : array_merge($values, [$value]);

    return ['action' => 'index', '?' => $query([$facet => $values] + $chosen, ['all' => 1])];
};
?>
<h1 class="h3 mb-3"><?= h(__('Search')) ?> <?= $this->Ui->helpLink('searching') ?></h1>
<form method="get" class="row g-2 align-items-end mb-3" role="search">
    <?php foreach ($chosen as $facet => $values) : ?>
        <?php foreach ($values as $value) : ?>
            <input type="hidden" name="<?= h($facet) ?>[]" value="<?= h($value) ?>">
        <?php endforeach; ?>
    <?php endforeach; ?>
    <input type="hidden" name="all" value="1">
    <div class="col-md-8">
        <label for="search-words" class="form-label small"><?= h(__('Words to find in titles and text, in any language')) ?></label>
        <input type="search" class="form-control" id="search-words" name="q" value="<?= h($words) ?>">
    </div>
    <div class="col-md-auto">
        <button type="submit" class="btn btn-primary"><?= h(__('Search')) ?></button>
    </div>
    <?php if ($searched) : ?>
        <div class="col-md-auto">
            <?= $this->Html->link(__('Start over'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
        </div>
    <?php endif; ?>
</form>

<?php if (!$searched) : ?>
    <p class="text-body-secondary"><?= h(__('Type words to find, or browse everything you can open:')) ?> <?= $this->Html->link(__('show all'), ['action' => 'index', '?' => ['all' => 1]]) ?></p>
<?php else : ?>
    <div class="row g-4">
        <aside class="col-lg-4" aria-label="<?= h(__('Facets')) ?>" id="search-facets">
            <?php foreach ($facetNames as $facet => $name) : ?>
                <?php
                $counts = $facets[$facet] ?? [];
                $values = array_keys($labels[$facet] ?? []);
                if (!$counts && !($chosen[$facet] ?? [])) {
                    continue;
                }
                ?>
                <section class="mb-3" data-facet="<?= h($facet) ?>">
                    <h2 class="h6 mb-1"><?= h($name) ?></h2>
                    <div class="list-group list-group-flush small" style="max-height: 16rem; overflow-y: auto">
                        <?php foreach ($values as $value) : ?>
                            <?php
                            $value = (string)$value;
                            $on = in_array($value, $chosen[$facet] ?? [], true);
                            if (!isset($counts[$value]) && !$on) {
                                continue;
                            }
                            ?>
                            <a class="list-group-item list-group-item-action d-flex justify-content-between gap-2 py-1<?= $on ? ' active' : '' ?>"
                                href="<?= $this->Url->build($toggle($facet, $value)) ?>" <?= $on ? 'aria-current="true"' : '' ?>>
                                <span><i class="bi <?= $on ? 'bi-check-square' : 'bi-square' ?>" aria-hidden="true"></i> <?= h($labels[$facet][$value] ?? $value) ?></span>
                                <span class="badge rounded-pill align-self-start <?= $on ? 'text-bg-light' : 'text-bg-secondary' ?>"><?= $this->Number->format($counts[$value] ?? 0) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </aside>
        <div class="col-lg-8">
            <p class="small text-body-secondary" id="search-count"><?= h(__n('{0} document', '{0} documents', $total, $this->Number->format($total))) ?></p>
            <div class="list-group mb-3" id="search-results">
                <?php foreach ($results as $result) : ?>
                    <?php $document = $result['document']; ?>
                    <a class="list-group-item list-group-item-action" href="<?= $this->Url->build(['controller' => $result['controller'], 'action' => 'view', $result['id']]) ?>">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <span class="fw-semibold">
                                <?php if ($document->get('code')) :
                                    ?><span class="font-monospace text-body-secondary me-1"><?= h((string)$document->get('code')) ?></span><?php
                                endif; ?><?= $this->Ui->text($document, 'title') ?>
                            </span>
                            <span class="badge text-bg-light border align-self-start"><?= h($singular[$result['type']] ?? $result['type']) ?></span>
                        </div>
                        <div class="small text-body-secondary"><?= h(implode(', ', array_map(fn($u) => (string)$u->get('name'), (array)$document->get('units')))) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if (!$results) : ?>
                <p class="text-body-secondary"><?= h(__('Nothing matches.')) ?></p>
            <?php endif; ?>
            <?php if ($pages > 1) : ?>
                <nav aria-label="<?= h(__('Pages')) ?>">
                    <ul class="pagination pagination-sm">
                        <?php for ($p = 1; $p <= $pages; $p++) : ?>
                            <li class="page-item<?= $p === $page ? ' active' : '' ?>"><?= $this->Html->link((string)$p, ['action' => 'index', '?' => $query($chosen, ['all' => 1, 'page' => $p])], ['class' => 'page-link']) ?></li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
