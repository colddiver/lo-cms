<?php
/**
 * A courseware document. Instructor sections only for instructors of its units; editing tools,
 * translation status and drafts for whoever may edit it.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var bool $instructor
 * @var bool $canEdit
 * @var bool $inUse
 * @var bool $signedIn
 * @var list<\Cake\Datasource\EntityInterface> $attachments
 * @var array<string, array{0: string, 1: string, 2?: string}> $sections
 * @var string $singular
 * @var string $plural
 * @var string $helpSlug
 * @var string $type
 * @var string $source
 * @var int|null $revisionCount
 * @var array<string, array{status: string, from: int|null}>|null $statuses
 * @var \App\Model\Entity\Revision|null $draft
 * @var list<\App\Model\Entity\Document> $usedInCourses
 * @var list<\App\Model\Entity\Curriculum> $usedInCurricula
 */
use App\Model\Behavior\TranslationStatusBehavior;
use App\Model\Table\AttachmentsTable;

$this->assign('title', (string)$document->title);
$element = fn(string $part) => $this->elementExists('documents/' . $type . '_' . $part) ? $this->element('documents/' . $type . '_' . $part) : '';
$hidden = 0;
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link($plural, ['action' => 'index']) ?></li>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
    <div>
        <div class="small text-body-secondary text-uppercase"><?= h($singular) ?></div>
        <h1 class="h3 mb-1"><?= $this->Ui->text($document, 'title') ?> <?= $this->Ui->helpLink($helpSlug) ?></h1>
        <div class="d-flex flex-wrap gap-1">
            <?php if (!$document->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?>
            <?= $this->Content->statusBadge($document->translation_status) ?>
            <?php foreach ($document->units ?? [] as $unit) : ?>
                <span class="badge text-bg-light border"><i class="bi bi-diagram-3" aria-hidden="true"></i> <?= h((string)$unit->get('name')) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($canEdit) : ?>
        <div class="d-flex flex-wrap gap-2">
            <?= $this->Html->link(__('Edit'), ['action' => 'edit', $document->id], ['class' => 'btn btn-primary']) ?>
            <?= $this->Form->postButton($document->active ? __('Retire') : __('Bring back'), ['action' => 'retire', $document->id], ['class' => 'btn btn-outline-secondary']) ?>
            <?php if (!$inUse) : ?>
                <?= $this->Form->postButton(__('Delete'), ['action' => 'delete', $document->id], ['class' => 'btn btn-outline-danger', 'confirm' => __('Delete this document and its attachments? Its history is kept.')]) ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($canEdit && !empty($draft)) : ?>
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><?= h(__('A draft (revision {0}, {1}) is waiting. This page shows the published version.', $draft->number, $this->Ui->dateTime($draft->created))) ?></span>
        <?= $this->Html->link(__('Continue the draft'), ['action' => 'edit', $document->id, '?' => ['draft' => $draft->number]], ['class' => 'btn btn-sm btn-outline-primary']) ?>
    </div>
<?php endif; ?>

<?= $element('meta') ?>

<?php foreach ($sections as $field => $section) : ?>
    <?php
    if ($section[1] === 'instructor' && !$instructor) {
        $hidden++;
        continue;
    }
    $html = $this->Content->markdown($document, $field, $attachments);
    if ($html === '') {
        continue;
    }
    ?>
    <section class="mb-4">
        <h2 class="h5 border-bottom pb-1"><?= h($section[0]) ?>
            <?php if ($section[1] === 'instructor') : ?><span class="badge text-bg-light border fw-normal small"><?= h(__('Instructors')) ?></span><?php endif; ?>
        </h2>
        <?= $html ?>
    </section>
<?php endforeach; ?>
<?php if ($hidden > 0) : ?>
    <p class="small text-body-secondary"><i class="bi bi-lock" aria-hidden="true"></i> <?= h(__('Instructor and learner workbook information is shown to instructors of this document\'s units.')) ?></p>
<?php endif; ?>

<?= $element('after') ?>

<?php if (!empty($usedInCourses)) : ?>
    <section class="mb-4">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Used in courses')) ?></h2>
        <ul>
            <?php foreach ($usedInCourses as $course) : ?>
                <li><?= $this->Html->link($course->get('code') . ' – ' . $course->title, ['controller' => 'Courses', 'action' => 'view', $course->id]) ?>
                    <?php if (!$course->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if (!empty($usedInCurricula)) : ?>
    <section class="mb-4" id="used-in-curricula">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Used in curricula')) ?></h2>
        <ul>
            <?php foreach ($usedInCurricula as $curriculum) : ?>
                <li><?= $this->Html->link((string)$curriculum->title, ['controller' => 'Curricula', 'action' => 'view', $curriculum->id]) ?>
                    <?php if (!$curriculum->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if ($attachments || $canEdit) : ?>
    <section class="mb-4" id="attachments">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Attachments')) ?> <?= $this->Ui->helpLink('formatting-and-attachments', 'attachments') ?></h2>
        <?php if (!$attachments) : ?>
            <p class="small text-body-secondary"><?= h(__('No attachments.')) ?></p>
        <?php else : ?>
            <ul class="list-unstyled">
                <?php foreach ($attachments as $attachment) : ?>
                    <li class="d-flex flex-wrap align-items-center gap-2 py-1 border-bottom">
                        <i class="bi <?= AttachmentsTable::isImage($attachment) ? 'bi-image' : 'bi-paperclip' ?>" aria-hidden="true"></i>
                        <a href="<?= h($this->Content->url($attachment)) ?>"><?= h((string)$attachment->get('filename')) ?></a>
                        <span class="small text-body-secondary"><?= h($this->Content->size((int)$attachment->get('size'))) ?></span>
                        <?php if ($attachment->get('description')) : ?><span class="small"><?= h((string)$attachment->get('description')) ?></span><?php endif; ?>
                        <?php if ($canEdit) : ?>
                            <code class="small user-select-all ms-auto"><?= h((AttachmentsTable::isImage($attachment) ? '!' : '') . '[' . ($attachment->get('description') ?: $attachment->get('filename')) . '](attachment:' . $attachment->get('filename') . ')') ?></code>
                            <?= $this->Form->postButton('<i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Remove {0}', $attachment->get('filename'))) . '</span>', ['controller' => 'Attachments', 'action' => 'delete', $attachment->get('id')], ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Remove {0}? Text that points to it will show it as missing.', $attachment->get('filename'))]) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($canEdit) : ?>
            <?= $this->Form->create(null, ['url' => ['controller' => 'Attachments', 'action' => 'add'], 'type' => 'file', 'class' => 'row g-2 align-items-end']) ?>
            <?= $this->Form->hidden('source', ['value' => $source]) ?>
            <?= $this->Form->hidden('foreign_key', ['value' => $document->id]) ?>
            <div class="col-md-5"><?= $this->Form->control('file', ['type' => 'file', 'label' => __('File'), 'required' => true]) ?></div>
            <div class="col-md-5"><?= $this->Form->control('description', ['label' => __('Description (the alternative text of an image)'), 'required' => false, 'maxlength' => 500]) ?></div>
            <div class="col-md-2 mb-3"><?= $this->Form->button(__('Attach'), ['class' => 'btn btn-outline-primary w-100']) ?></div>
            <?= $this->Form->end() ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($signedIn || $canEdit) : ?>
    <section class="mb-4 small">
        <h2 class="h6 text-body-secondary"><?= h(__('About this document')) ?></h2>
        <dl class="row mb-0">
            <dt class="col-sm-3"><?= h(__('Written in')) ?></dt>
            <dd class="col-sm-9"><?= h($this->Ui->localeOptions()[$document->reference_locale] ?? $document->reference_locale) ?></dd>
            <?php if ($canEdit && $statuses !== null) : ?>
                <dt class="col-sm-3"><?= h(__('Translations')) ?> <?= $this->Ui->helpLink('translating-content', 'status') ?></dt>
                <dd class="col-sm-9">
                    <?php foreach ($this->Ui->localeOptions() as $locale => $name) : ?>
                        <?php if ($locale === $document->reference_locale) {
                            continue;
                        } ?>
                        <?php $status = $statuses[$locale]['status'] ?? null; ?>
                        <span class="me-3"><?= h($name) ?>:
                            <?php if ($status === null) : ?>
                                <span class="badge text-bg-secondary"><?= h(__('Missing')) ?></span>
                            <?php else : ?>
                                <span class="badge <?= $status === TranslationStatusBehavior::CURRENT ? 'text-bg-success' : ($status === TranslationStatusBehavior::OUTDATED ? 'text-bg-warning' : 'text-bg-info') ?>"><?= h(TranslationStatusBehavior::labels()[$status] ?? $status) ?></span>
                            <?php endif; ?>
                        </span>
                    <?php endforeach; ?>
                </dd>
            <?php endif; ?>
            <?php if (isset($revisionCount) && ($instructor || !in_array('instructor', array_column($sections, 1), true))) : ?>
                <dt class="col-sm-3"><?= h(__('History')) ?></dt>
                <dd class="col-sm-9"><?= $this->Html->link(__n('{0} revision', '{0} revisions', $revisionCount, $revisionCount), ['action' => 'revisions', $document->id]) ?></dd>
            <?php endif; ?>
            <?php if (isset($reviewState)) : ?>
                <dt class="col-sm-3"><?= h(__('Review')) ?> <?= $this->Ui->helpLink('reviewing-courseware') ?></dt>
                <dd class="col-sm-9" id="review-state"><?= $this->element('review_state', ['state' => $reviewState, 'reviewers' => $reviewers ?? null, 'source' => $source, 'id' => (int)$document->id]) ?></dd>
            <?php endif; ?>
        </dl>
    </section>
<?php endif; ?>
