<?php
/**
 * A course's code, planned duration and prerequisites.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Course $document
 * @var array<int, string> $prerequisiteOptions
 */
?>
<div class="row g-3">
    <div class="col-sm-4 col-lg-2"><?= $this->Form->control('code', ['label' => __('Code'), 'maxlength' => 30, 'class' => 'form-control font-monospace', 'id' => 'course-code']) ?></div>
    <div class="col-sm-8 col-lg-3"><?= $this->Form->control('duration_minutes', [
        'label' => __('Planned duration (minutes)'),
        'type' => 'number',
        'min' => 0,
        'step' => 15,
        'id' => 'duration-minutes',
        'help' => __('Compared with the delivery time of the outline\'s activities.'),
    ]) ?></div>
    <div class="col-lg-7">
        <?= $this->Form->control('prerequisites._ids', [
            'label' => __('Prerequisite courses'),
            'type' => 'select',
            'multiple' => 'checkbox',
            'options' => $prerequisiteOptions,
            'empty' => false,
            'templates' => ['checkboxWrapper' => '<div class="form-check form-check-inline small">{{label}}</div>'],
        ]) ?>
        <?php if (!$prerequisiteOptions) : ?>
            <p class="small text-body-secondary"><?= h(__('No other course yet.')) ?></p>
        <?php endif; ?>
    </div>
</div>
