<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var array<string, array<int, string>> $competencyOptions
 * @var bool $aiDrafting
 */
?>
<div class="row g-3">
    <div class="col-lg-8">
        <?= $this->Form->control('competencies._ids', [
            'label' => __('Sub-competencies it assesses'),
            'type' => 'select',
            'multiple' => true,
            'options' => $competencyOptions,
            'size' => 10,
            'id' => 'exam-competencies',
            'help' => __('Hold Ctrl (or ⌘) to choose several.'),
        ]) ?>
    </div>
    <?php if ($aiDrafting) : ?>
        <div class="col-lg-4 align-self-center">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-ai-draft="exam-items"
                data-url="<?= h($this->Url->build($document->isNew() ? ['action' => 'draftItems'] : ['action' => 'draftItems', $document->id])) ?>"
                data-assesses="<?= h(__('Assesses: {0}')) ?>">
                <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Draft exam items')) ?>
            </button>
            <?= $this->Ui->helpLink('exams', 'ai-draft') ?>
            <div class="small text-body-secondary mt-1" aria-live="polite" data-ai-draft-result></div>
        </div>
    <?php endif; ?>
</div>
