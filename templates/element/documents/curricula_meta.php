<?php
/**
 * The competency table a curriculum leads to, and the planned duration of its courses.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Curriculum $document
 * @var \App\Service\Curricula\CurriculumOutline $outline
 */
$table = $document->competency_table;
$time = $outline->courseDuration();
?>
<dl class="row mb-4" id="curriculum-facts">
    <dt class="col-sm-3"><?= h(__('Leads to')) ?></dt>
    <dd class="col-sm-9"><?= $table !== null ? $this->Html->link((string)$table->get('title'), ['controller' => 'CompetencyTables', 'action' => 'view', $table->get('id')]) : '' ?>
        <?php if ($table !== null && $table->get('job')) : ?><span class="text-body-secondary">· <?= h((string)$table->get('job')) ?></span><?php endif; ?></dd>
    <dt class="col-sm-3"><?= h(__('Planned duration of the courses')) ?></dt>
    <dd class="col-sm-9"><?= h($this->Ui->duration($time['minutes'])) ?>
        <?php if ($time['unknown'] > 0) : ?>
            <div class="small text-body-secondary"><?= h(__n('{0} course has no planned duration.', '{0} courses have no planned duration.', $time['unknown'], $time['unknown'])) ?></div>
        <?php endif; ?>
    </dd>
</dl>
