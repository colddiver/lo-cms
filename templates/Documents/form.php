<?php
/**
 * Add or edit a courseware document: the reference text beside its translations, field by field.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var array<int, string> $unitOptions
 * @var array<string, string> $locales
 * @var bool $aiTranslation
 * @var array<string, array{status: string, from: int|null}>|null $statuses
 * @var array<string, array<string, string>>|null $changes
 * @var list<\Cake\Datasource\EntityInterface>|null $attachments
 * @var array<string, array{0: string, 1: string, 2?: string}> $sections
 * @var list<string> $translatedFields
 * @var string $singular
 * @var string $plural
 * @var string $helpSlug
 * @var string $type
 * @var string $source
 * @var string|null $lockHeldBy
 * @var \App\Model\Entity\Revision|null $draft
 * @var \App\Model\Entity\Revision|null $openedDraft
 */
use App\Model\Behavior\TranslationStatusBehavior;
use App\Service\Content\WordDiff;

$isNew = $document->isNew();
$heading = $isNew ? __('New: {0}', mb_strtolower($singular)) : __('Edit: {0}', (string)$document->getOriginal('title'));
$this->assign('title', $heading);
$reference = (string)($document->reference_locale ?: array_key_first($locales));
$others = array_diff_key($locales, [$reference => true]);
$statuses ??= [];
$changes ??= [];
$column = 'col-lg-' . max(3, intdiv(12, count($others) + 1));
$translateUrl = $this->Url->build($isNew ? ['action' => 'translate'] : ['action' => 'translate', $document->id]);
$formOptions = [
    'id' => 'document-form',
    'data-translate-url' => $translateUrl,
    'data-sync-url' => $isNew ? '' : $this->Url->build(['action' => 'sync', $document->id]),
    'data-fields' => json_encode($translatedFields),
    'data-busy' => __('Working…'),
    'data-filled' => __('Filled in by a model: read it before saving.'),
];
if (!$isNew) {
    $formOptions += [
        'data-lock-url' => $this->Url->build(['controller' => 'Locks', 'action' => 'renew']),
        'data-lock-source' => $source,
        'data-lock-key' => $document->id,
    ];
}
$labels = ['title' => [__('Title'), 'all']] + $sections;
$translationField = function (string $locale, string $field, array $label) use ($document): string {
    $options = ['label' => ['text' => $label[0], 'class' => 'visually-hidden'], 'required' => false, 'data-locale' => $locale, 'data-field' => $field];
    if ($field !== 'title') {
        $options += ['type' => 'textarea', 'rows' => 8, 'class' => 'form-control font-monospace small'];
    }

    return $this->Form->control("_translations.{$locale}.{$field}", $options);
};
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link($plural, ['action' => 'index']) ?></li>
        <?php if (!$isNew) : ?>
            <li class="breadcrumb-item"><?= $this->Html->link((string)$document->getOriginal('title'), ['action' => 'view', $document->id]) ?></li>
        <?php endif; ?>
        <li class="breadcrumb-item active" aria-current="page"><?= h($isNew ? __('New') : __('Edit')) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h($heading) ?> <?= $this->Ui->helpLink($helpSlug, 'editing') ?></h1>
<?php if (!empty($lockHeldBy)) : ?>
    <div class="alert alert-warning"><?= h(__('{0} is editing this record. You can read it, but your changes cannot be saved until they finish.', $lockHeldBy)) ?></div>
<?php endif; ?>
<div class="alert alert-warning" id="lock-status" hidden></div>
<?php if (!empty($openedDraft)) : ?>
    <div class="alert alert-info"><?= h(__('You are editing the draft (revision {0}). Save publishes it; Save draft keeps it as a draft.', $openedDraft->number)) ?></div>
<?php elseif (!empty($draft)) : ?>
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><?= h(__('A draft (revision {0}, {1}) is newer than the published version shown here.', $draft->number, $this->Ui->dateTime($draft->created))) ?></span>
        <?= $this->Html->link(__('Continue the draft'), ['action' => 'edit', $document->id, '?' => ['draft' => $draft->number]], ['class' => 'btn btn-sm btn-outline-primary']) ?>
    </div>
<?php endif; ?>

<?php if (!empty($proposalItem)) : ?>
    <div class="alert alert-info" id="proposal-notice">
        <i class="bi bi-stars" aria-hidden="true"></i>
        <?= h(__('The form holds what the assistant proposed. Check it and save: the proposal is then marked edited. Leave without saving to keep it to review.')) ?>
        <?php if ($proposalItem->note) : ?><div class="small mt-1"><?= h(__('Why: {0}', $proposalItem->note)) ?></div><?php endif; ?>
        <?php if (!empty($proposalChanged)) : ?>
            <div class="fw-semibold mt-1"><?= h(__('The document has changed since this was proposed: the proposed text replaces the newer text. Compare them in its history before you save.')) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?= $this->Form->create($document, $formOptions) ?>
<?= $this->Form->hidden('ai_run_id', ['value' => !empty($proposalItem) ? (string)$proposalItem->ai_run_id : '', 'id' => 'ai-run-id']) ?>
<?php if (!empty($proposalItem)) : ?>
    <?= $this->Form->hidden('proposal_item', ['value' => $proposalItem->id]) ?>
<?php endif; ?>

<div class="row g-3 align-items-end border-bottom pb-2 mb-3 sticky-top bg-body pt-2">
    <div class="<?= $column ?>">
        <div class="fw-semibold"><?= h(__('Reference language')) ?></div>
        <?= $this->Form->control('reference_locale', ['label' => ['text' => __('Reference language'), 'class' => 'visually-hidden'], 'options' => $locales, 'class' => 'form-select form-select-sm', 'id' => 'reference-locale']) ?>
    </div>
    <?php foreach ($others as $locale => $name) : ?>
        <?php $status = $statuses[$locale]['status'] ?? null; ?>
        <div class="<?= $column ?>" data-translation-head="<?= h($locale) ?>">
            <div class="fw-semibold"><?= h(__('Translation: {0}', $name)) ?>
                <?php if ($status !== null) : ?>
                    <span class="badge <?= $status === TranslationStatusBehavior::CURRENT ? 'text-bg-success' : ($status === TranslationStatusBehavior::OUTDATED ? 'text-bg-warning' : 'text-bg-info') ?>"><?= h(TranslationStatusBehavior::labels()[$status] ?? $status) ?></span>
                <?php endif; ?>
                <?= $this->Ui->helpLink('translating-content', 'editing') ?>
            </div>
            <div class="d-flex flex-wrap gap-1 mb-3">
                <?php if ($aiTranslation) : ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-ai="translate" data-locale="<?= h($locale) ?>"><i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Translate')) ?></button>
                    <?php if ($status === TranslationStatusBehavior::OUTDATED) : ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-ai="sync" data-locale="<?= h($locale) ?>"><i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Update from the reference')) ?></button>
                    <?php endif; ?>
                <?php endif; ?>
                <?= $this->Form->hidden("translation_review.{$locale}", ['value' => $status === TranslationStatusBehavior::REVIEW ? '1' : '0', 'data-review' => $locale]) ?>
                <span class="form-check small ms-1" data-reviewed="<?= h($locale) ?>" <?= $status === TranslationStatusBehavior::REVIEW ? '' : 'hidden' ?>>
                    <input type="checkbox" class="form-check-input" id="reviewed-<?= h($locale) ?>">
                    <label class="form-check-label" for="reviewed-<?= h($locale) ?>"><?= h(__('I have reviewed this translation')) ?></label>
                </span>
            </div>
            <div class="small text-body-secondary" aria-live="polite" data-ai-result="<?= h($locale) ?>"></div>
        </div>
    <?php endforeach; ?>
</div>

<?php $first = true; ?>
<?php foreach ($labels as $field => $label) : ?>
    <div class="row g-3 mb-2">
        <div class="<?= $column ?>">
            <?php if ($field === 'title') : ?>
                <?= $this->Form->control('title', ['label' => $label[0], 'data-field' => 'title', 'data-reference' => '1']) ?>
            <?php else : ?>
                <?= $this->Form->control($field, [
                    'label' => $label[0] . ($label[1] === 'instructor' ? ' (' . __('instructors') . ')' : ''),
                    'type' => 'textarea',
                    'rows' => 8,
                    'class' => 'form-control font-monospace small',
                    'help' => $label[2] ?? null,
                    'data-field' => $field,
                    'data-reference' => '1',
                ]) ?>
            <?php endif; ?>
        </div>
        <?php foreach ($others as $locale => $name) : ?>
            <div class="<?= $column ?>" lang="<?= h(str_replace('_', '-', $locale)) ?>">
                <div class="form-label small text-body-secondary"><?= h($label[0]) ?> · <?= h($name) ?></div>
                <?= $translationField($locale, $field, $label) ?>
                <?php if (isset($changes[$locale][$field]) && trim($changes[$locale][$field]) !== trim((string)$document->get($field))) : ?>
                    <details class="small mb-2">
                        <summary><?= h(__('What changed in the reference since this translation')) ?></summary>
                        <div class="border rounded p-2 diff"><?= WordDiff::html($changes[$locale][$field], (string)$document->get($field)) ?></div>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($first) : ?>
        <?php $first = false; ?>
        <?php if ($this->elementExists('documents/' . $type . '_form')) : ?>
            <div class="row g-3 mb-3"><div class="col-lg-12"><?= $this->element('documents/' . $type . '_form') ?></div></div>
        <?php endif; ?>
        <p class="small text-body-secondary"><?= h(__('Text is Markdown: ## for a heading, - for a list, **bold**, [a link](https://…), and ![description](attachment:file.png) for an attached image.')) ?> <?= $this->Ui->helpLink('formatting-and-attachments', 'formatting') ?></p>
    <?php endif; ?>
<?php endforeach; ?>

<?php if (!empty($attachments)) : ?>
    <p class="small"><span class="text-body-secondary"><?= h(__('Attachments')) ?>:</span>
        <?php foreach ($attachments as $attachment) : ?>
            <code class="me-2 user-select-all"><?= h('attachment:' . $attachment->get('filename')) ?></code>
        <?php endforeach; ?>
    </p>
<?php endif; ?>

<?php if ($this->elementExists('documents/' . $type . '_form_after')) : ?>
    <?= $this->element('documents/' . $type . '_form_after') ?>
<?php endif; ?>

<div class="row g-3 mt-2">
    <div class="col-lg-6">
        <?= $this->Form->control('units._ids', ['label' => __('Units'), 'type' => 'select', 'multiple' => 'checkbox', 'options' => $unitOptions, 'help' => __('The units that own it: their instructors can edit it.')]) ?>
    </div>
    <div class="col-lg-6">
        <?= $this->Form->control('revision_comment', ['label' => __('Comment for the history (optional)'), 'required' => false, 'maxlength' => 500]) ?>
        <?php if (!$isNew && $others) : ?>
            <?= $this->Form->control('minor_change', ['type' => 'checkbox', 'label' => __('Minor change (spelling, layout): translations stay current'), 'required' => false]) ?>
        <?php endif; ?>
    </div>
</div>
<div class="d-flex flex-wrap gap-2 mb-4">
    <?= $this->Form->button(__('Save'), ['name' => 'save', 'value' => '1']) ?>
    <?php if (!$isNew) : ?>
        <?= $this->Form->button(__('Save draft'), ['name' => 'save_draft', 'value' => '1', 'class' => 'btn btn-outline-primary']) ?>
    <?php endif; ?>
    <?= $this->Html->link(__('Cancel'), $isNew ? ['action' => 'index'] : ['action' => 'view', $document->id], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<?= $this->Form->end() ?>
<?= $this->Html->script('documents', ['block' => true]) ?>
