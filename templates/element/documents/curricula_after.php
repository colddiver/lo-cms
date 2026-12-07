<?php
/**
 * A curriculum's outline, and how it covers its competency table.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Curriculum $document
 * @var \App\Service\Curricula\CurriculumOutline $outline
 * @var \App\Service\Curricula\Coverage $coverage
 */
use App\Model\Entity\CurriculumItem;
use App\Service\Curricula\Coverage;

$groups = $outline->groups();
$rows = $coverage->rows();
$summary = $coverage->summary();
$counted = $summary[Coverage::COVERED] + $summary[Coverage::PARTIAL] + $summary[Coverage::NONE];
$signedIn = $this->Access->signedIn();
$names = CurriculumItem::typeNames();
$icons = [
    CurriculumItem::STAFFING => 'bi-person-badge',
    CurriculumItem::EXTERNAL => 'bi-building',
    CurriculumItem::COURSE => 'bi-mortarboard',
];
$statusClasses = [
    Coverage::COVERED => 'text-bg-success',
    Coverage::PARTIAL => 'text-bg-warning',
    Coverage::NONE => 'text-bg-danger',
    Coverage::NOT_APPLICABLE => 'text-bg-light border',
];
$recordLink = function (CurriculumItem $item): string {
    $record = $item->record();
    if ($record === null) {
        return h('#' . $item->recordId());
    }
    $text = $item->type === CurriculumItem::COURSE ? $record->get('code') . ' – ' . $record->title : (string)$record->title;
    $link = $this->Html->link($text, ['controller' => CurriculumItem::RECORDS[$item->type][2], 'action' => 'view', $record->id]);

    return $link . (!$record->active ? ' <span class="badge text-bg-secondary">' . h(__('Retired')) . '</span>' : '');
};
$competency = fn($node) => $signedIn ? $this->Competency->link($node) : $this->Competency->text($node);
?>
<section class="mb-4" id="outline">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Curriculum outline')) ?> <?= $this->Ui->helpLink('curricula-and-coverage', 'outline') ?></h2>
    <?php if (!$groups) : ?>
        <p class="small text-body-secondary"><?= h(__('The outline is empty.')) ?></p>
    <?php endif; ?>
    <?php $groupNumber = 0; ?>
    <?php foreach ($groups as $group) : ?>
        <div class="mb-3">
            <?php if ($group['group'] !== null) : ?>
                <?php $groupNumber++; [$title, $untranslated] = $group['group']->groupTitle($document->reference_locale); ?>
                <h3 class="h6 mb-1 d-flex flex-wrap gap-2 align-items-baseline">
                    <span><?= h(__('Group {0}:', $groupNumber)) ?> <span<?= $untranslated ? ' lang="' . h(str_replace('_', '-', $document->reference_locale)) . '"' : '' ?>><?= h($title) ?></span></span>
                    <?php if ($untranslated) : ?><span class="badge text-bg-light border fw-normal"><?= h(__('not translated')) ?></span><?php endif; ?>
                </h3>
            <?php endif; ?>
            <ul class="list-unstyled ms-3 mb-0">
                <?php foreach ($group['entries'] as $item) : ?>
                    <?php $record = $item->record(); ?>
                    <li class="py-1">
                        <i class="bi <?= $icons[$item->type] ?? 'bi-dot' ?> text-body-secondary" aria-hidden="true"></i>
                        <span class="small text-body-secondary"><?= h($names[$item->type] ?? $item->type) ?>:</span>
                        <span class="fw-semibold"><?= $recordLink($item) ?></span>
                        <?php if ($item->type === CurriculumItem::COURSE && $record?->get('duration_minutes') !== null) : ?>
                            <span class="small text-body-secondary">· <?= h($this->Ui->duration((int)$record->get('duration_minutes'))) ?></span>
                        <?php elseif ($item->type === CurriculumItem::EXTERNAL && $record?->get('provider')) : ?>
                            <span class="small text-body-secondary">· <?= h((string)$record->get('provider')) ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</section>

<section class="mb-4" id="coverage">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Coverage of the competency table')) ?> <?= $this->Ui->helpLink('curricula-and-coverage', 'coverage') ?></h2>
    <?php if (!$rows) : ?>
        <p class="small text-body-secondary"><?= h(__('The competency table has no rows yet.')) ?></p>
    <?php else : ?>
        <p class="small text-body-secondary"><?= h(__('For each competency the table asks for: the staffing processes, external training and courses of the outline that give it, and the environment they reach.')) ?></p>
        <div class="d-flex flex-wrap gap-2 mb-2" id="coverage-summary">
            <?php foreach (Coverage::statusNames() as $status => $name) : ?>
                <?php if ($status === Coverage::NOT_APPLICABLE && $summary[$status] === 0) {
                    continue;
                } ?>
                <span class="badge <?= $statusClasses[$status] ?> fs-6 fw-normal" data-status="<?= h($status) ?>"><?= h($name) ?>: <?= $this->Number->format($summary[$status]) ?></span>
            <?php endforeach; ?>
        </div>
        <?php if ($counted > 0) : ?>
            <div class="progress-stacked mb-3" style="height: .75rem" role="img" aria-label="<?= h(__('{0} of {1} competencies covered', $summary[Coverage::COVERED], $counted)) ?>">
                <?php foreach ([Coverage::COVERED => 'bg-success', Coverage::PARTIAL => 'bg-warning', Coverage::NONE => 'bg-danger'] as $status => $class) : ?>
                    <?php if ($summary[$status] > 0) : ?>
                        <div class="progress" style="width: <?= round(100 * $summary[$status] / $counted, 2) ?>%"><div class="progress-bar <?= $class ?>"></div></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <table class="table table-sm align-middle small" id="coverage-table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col"><?= h(__('Competency')) ?></th>
                    <th scope="col"><?= h(__('Required')) ?></th>
                    <th scope="col"><?= h(__('Coverage')) ?></th>
                    <th scope="col"><?= h(__('Acquired through')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $i => $row) : ?>
                    <tr data-status="<?= h($row['status']) ?>">
                        <td><?= $this->Number->format($i + 1) ?></td>
                        <td><?= $competency($row['competency']) ?>
                            <?php if ($row['asked'] > 1 || $row['short']) : ?>
                                <div class="text-body-secondary"><?= h(__('{0} of {1} sub-competencies at the required environment', $row['met'], $row['asked'])) ?></div>
                                <?php if ($row['short'] && $row['status'] !== Coverage::NOT_APPLICABLE) : ?>
                                    <details>
                                        <summary class="text-body-secondary"><?= h(__('Short of')) ?></summary>
                                        <ul class="mb-0">
                                            <?php foreach ($row['short'] as $node) : ?>
                                                <li><?= $competency($node) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><?= $this->Competency->environment($row['item']->performance_environment) ?></td>
                        <td><span class="badge <?= $statusClasses[$row['status']] ?>"><?= h(Coverage::statusNames()[$row['status']]) ?></span>
                            <?php if ($row['status'] === Coverage::PARTIAL && $row['given'] === $row['asked']) : ?>
                                <div class="text-body-secondary"><?= h(__('Below the required environment')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$row['sources']) : ?>
                                <span class="text-body-secondary">—</span>
                            <?php endif; ?>
                            <?php foreach ($row['sources'] as $source) : ?>
                                <div>
                                    <i class="bi <?= $icons[$source['item']->type] ?? 'bi-dot' ?> text-body-secondary" title="<?= h($names[$source['item']->type] ?? '') ?>" aria-hidden="true"></i>
                                    <span class="visually-hidden"><?= h($names[$source['item']->type] ?? '') ?>:</span>
                                    <?= $recordLink($source['item']) ?>
                                    <?php foreach ($source['codes'] as $code) : ?>
                                        <?php if ($code === '') : ?>
                                            <span class="badge text-bg-light border" title="<?= h(__('Taught directly in a group, without an activity: no environment.')) ?>"><?= h(__('no environment')) ?></span>
                                        <?php else : ?>
                                            <span class="badge text-bg-light border"><?= h($code) ?></span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if ($row['asked'] > 1) : ?>
                                        <span class="text-body-secondary">(<?= h(__('{0} of {1}', $source['count'], $row['asked'])) ?>)</span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
