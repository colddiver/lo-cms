<?php
/**
 * A course's code, duration and prerequisites.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Course $document
 * @var \App\Service\Courses\CourseOutline $outline
 * @var list<\App\Model\Entity\Document> $requiredBy
 */
$time = $outline->deliveryTime();
$planned = $document->duration_minutes;
$prerequisites = (array)$document->get('prerequisites');
$courseLink = fn($course) => $this->Html->link($course->get('code') . ' – ' . $course->title, ['action' => 'view', $course->id]);
?>
<dl class="row mb-4" id="course-facts">
    <dt class="col-sm-3"><?= h(__('Code')) ?></dt>
    <dd class="col-sm-9 font-monospace"><?= h($document->code) ?></dd>
    <dt class="col-sm-3"><?= h(__('Planned duration')) ?></dt>
    <dd class="col-sm-9"><?= $planned !== null ? h($this->Ui->duration($planned)) : '<span class="text-body-secondary">' . h(__('Not set')) . '</span>' ?></dd>
    <dt class="col-sm-3"><?= h(__('Delivery time of the activities')) ?> <?= $this->Ui->helpLink('courses-and-outlines', 'timeframe') ?></dt>
    <dd class="col-sm-9" data-delivery-total>
        <?= h($this->Ui->duration($time['minutes'])) ?>
        <?php if ($planned !== null && $time['minutes'] > $planned) : ?>
            <span class="badge text-bg-warning"><?= h(__('{0} over the planned duration', $this->Ui->duration($time['minutes'] - $planned))) ?></span>
        <?php elseif ($planned !== null && $time['minutes'] > 0) : ?>
            <span class="badge text-bg-success"><?= h(__('Fits the planned duration')) ?></span>
        <?php endif; ?>
        <?php if ($time['unknown'] > 0) : ?>
            <div class="small text-body-secondary"><?= h(__n('{0} activity has no delivery time.', '{0} activities have no delivery time.', $time['unknown'], $time['unknown'])) ?></div>
        <?php endif; ?>
    </dd>
    <dt class="col-sm-3"><?= h(__('Prerequisites')) ?></dt>
    <dd class="col-sm-9">
        <?php if (!$prerequisites) : ?>
            <span class="text-body-secondary"><?= h(__('None')) ?></span>
        <?php else : ?>
            <?= implode(', ', array_map($courseLink, $prerequisites)) ?>
        <?php endif; ?>
    </dd>
    <?php if ($requiredBy) : ?>
        <dt class="col-sm-3"><?= h(__('Required by')) ?></dt>
        <dd class="col-sm-9"><?= implode(', ', array_map($courseLink, $requiredBy)) ?></dd>
    <?php endif; ?>
</dl>
