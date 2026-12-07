<?php
/**
 * A generated manual: what it is, its warnings, and its bill of material (each document that went
 * into it, at the revision it had).
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Publication $publication
 * @var \Cake\Datasource\EntityInterface|null $creator
 * @var bool $canDelete
 * @var bool $signedIn
 */
use App\Controller\PublicationsController;
use App\I18n\Locales;
use App\Model\Entity\Publication;

$course = $publication->course;
assert($course !== null);
$name = Publication::typeNames()[$publication->type];
$this->assign('title', $name . ' · ' . $course->get('code'));
$kinds = [
    'Courses' => __('Course'),
    'LearningActivities' => __('Learning activity'),
    'LearningObjects' => __('Learning object'),
    'Exams' => __('Exam'),
    'ReferenceDocuments' => __('Reference'),
];
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Courses'), ['controller' => 'Courses', 'action' => 'index']) ?></li>
        <li class="breadcrumb-item"><?= $this->Html->link(trim($course->get('code') . ' ' . $course->get('title')), ['controller' => 'Courses', 'action' => 'view', $course->get('id'), '#' => 'publications']) ?></li>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <div class="small text-body-secondary text-uppercase"><?= h(__('Publication')) ?></div>
        <h1 class="h3 mb-1"><?= h($name) ?> <?= $this->Ui->helpLink('publishing-manuals', 'bill-of-material') ?></h1>
        <span class="badge <?= $publication->isDraft() ? 'text-bg-warning' : 'text-bg-success' ?>"><?= h(Publication::releaseNames()[$publication->release]) ?></span>
    </div>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' . h(__('Open the PDF')), ['action' => 'download', $publication->id], ['class' => 'btn btn-primary', 'escape' => false, 'id' => 'publication-download']) ?>
        <?php if ($canDelete) : ?>
            <?= $this->Form->postLink(__('Delete the draft'), ['action' => 'delete', $publication->id], [
                'class' => 'btn btn-outline-danger',
                'confirm' => __('Delete this draft? Official releases are kept; drafts can be generated again.'),
            ]) ?>
        <?php endif; ?>
    </div>
</div>

<dl class="row mb-4" id="publication-facts">
    <dt class="col-sm-3"><?= h(__('Course')) ?></dt>
    <dd class="col-sm-9"><?= h(trim($course->get('code') . ' ' . $course->get('title'))) ?></dd>
    <dt class="col-sm-3"><?= h(__('Language')) ?></dt>
    <dd class="col-sm-9"><?= h(Locales::active()[$publication->locale] ?? $publication->locale) ?></dd>
    <dt class="col-sm-3"><?= h(__('Generated')) ?></dt>
    <dd class="col-sm-9"><?= h($this->Ui->dateTime($publication->created)) ?><?php if ($creator !== null) : ?> · <?= h(trim($creator->get('first_name') . ' ' . $creator->get('last_name')) ?: (string)$creator->get('username')) ?><?php endif; ?></dd>
    <dt class="col-sm-3"><?= h(__('Pages')) ?></dt>
    <dd class="col-sm-9"><?= $this->Number->format($publication->pages) ?> · <?= h($this->Content->size($publication->size)) ?></dd>
</dl>

<?php if ($publication->warnings) : ?>
    <section class="mb-4" id="publication-warnings">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Warnings')) ?> <?= $this->Ui->helpLink('publishing-manuals', 'warnings') ?></h2>
        <ul class="mb-0">
            <?php foreach ($publication->warnings as $warning) : ?>
                <li><?= h($warning) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="mb-4" id="bill-of-material">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Bill of material')) ?></h2>
    <p class="small text-body-secondary"><?= h(__('Every document in this manual, at the revision printed.')) ?></p>
    <table class="table table-sm align-middle">
        <thead>
            <tr>
                <th scope="col"><?= h(__('Type')) ?></th>
                <th scope="col"><?= h(__('Title')) ?></th>
                <th scope="col" class="text-end"><?= h(__('Revision')) ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($publication->publication_items as $item) : ?>
                <?php
                $source = (string)$item->get('source');
                $controller = PublicationsController::CONTROLLERS[$source] ?? null;
                ?>
                <tr>
                    <td class="text-body-secondary"><?= h($kinds[$source] ?? $source) ?></td>
                    <td><?= $signedIn && $controller !== null
                        ? $this->Html->link((string)$item->get('title'), ['controller' => $controller, 'action' => 'view', $item->get('foreign_key')])
                        : h((string)$item->get('title')) ?></td>
                    <td class="text-end font-monospace">
                        <?php if ($item->get('revision') === null) : ?>
                            <span class="text-body-secondary">—</span>
                        <?php elseif ($signedIn && $controller !== null) : ?>
                            <?= $this->Html->link((string)$item->get('revision'), ['controller' => $controller, 'action' => 'revisions', $item->get('foreign_key')]) ?>
                        <?php else : ?>
                            <?= h((string)$item->get('revision')) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>
