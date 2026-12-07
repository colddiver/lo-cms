<?php
/**
 * The competency table a curriculum leads to.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Curriculum $document
 * @var array<int, string> $tableOptions
 */
?>
<div class="row g-3">
    <div class="col-lg-6"><?= $this->Form->control('competency_table_id', [
        'label' => __('Competency table it leads to'),
        'options' => $tableOptions,
        'empty' => __('Choose…'),
        'id' => 'competency-table',
        'help' => __('The job or role: its coverage is worked out against this table.'),
    ]) ?></div>
</div>
