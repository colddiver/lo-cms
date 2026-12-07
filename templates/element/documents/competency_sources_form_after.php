<?php
/**
 * The competencies external training or a staffing process gives, each at an environment.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var string $source
 */
?>
<section class="mb-3" id="covered-competencies">
    <h2 class="h5 border-bottom pb-1"><?= h($source === 'StaffingProcesses' ? __('Competencies a new hire brings') : __('Competencies it gives')) ?> <?= $this->Ui->helpLink('external-training-and-staffing', 'competencies') ?></h2>
    <p class="small text-body-secondary"><?= h(__('Each at the environment where the person has shown it. A curriculum counts these towards its competency table.')) ?></p>
    <?= $this->element('competency_rows', [
        'name' => 'covered_competencies',
        'items' => (array)$document->get('covered_competencies'),
        'error' => (bool)$document->getError('covered_competencies'),
        'addTitle' => __('Add'),
    ]) ?>
</section>
