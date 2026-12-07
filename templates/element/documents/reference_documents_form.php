<?php
/**
 * @var \App\View\AppView $this
 * @var array<int, string> $competencyOptions
 */
?>
<div class="col-lg-6">
    <?= $this->Form->control('competency_id', [
        'label' => __('Competency (optional)'),
        'options' => $competencyOptions,
        'empty' => __('(none)'),
        'help' => __('Tie the reference to the competency it supports, if it has one.'),
    ]) ?>
</div>
