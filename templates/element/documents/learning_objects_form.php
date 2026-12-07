<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var array<string, array<int, string>> $competencyOptions
 * @var array<int, string> $referenceOptions
 * @var array<int, string> $chosenReferences
 * @var list<int> $chosenOrder
 * @var bool $aiDrafting
 */
?>
<div class="row g-3">
    <div class="col-lg-6">
        <?= $this->Form->control('competency_id', [
            'label' => __('Sub-competency'),
            'options' => $competencyOptions,
            'empty' => __('Choose…'),
            'id' => 'competency-id',
            'help' => __('The one sub-competency this learning object is built around.'),
        ]) ?>
    </div>
    <div class="col-lg-6">
        <?= $this->element('documents/ordered_list', [
            'name' => 'learning_object_references',
            'key' => 'reference_document_id',
            'label' => __('References it includes'),
            'options' => $referenceOptions,
            'order' => $chosenOrder,
            'chosen' => $chosenReferences,
            'empty' => __('No references. Shared material lives in references, included here rather than copied.'),
        ]) ?>
    </div>
</div>
<?php if ($aiDrafting) : ?>
    <div class="mb-3">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-ai-draft="fields"
            data-url="<?= h($this->Url->build($document->isNew() ? ['action' => 'draft'] : ['action' => 'draft', $document->id])) ?>"
            data-confirm="<?= h(__('Replace the reference, instructor and learner workbook information with a draft?')) ?>">
            <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Draft the content')) ?>
        </button>
        <span class="small text-body-secondary ms-2" aria-live="polite" data-ai-draft-result></span>
        <?= $this->Ui->helpLink('learning-objects', 'ai-draft') ?>
    </div>
<?php endif; ?>
