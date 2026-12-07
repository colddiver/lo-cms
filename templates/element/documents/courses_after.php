<?php
/**
 * A course's outline, the competencies it teaches, its exams (instructors) and the AI checks.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Course $document
 * @var \App\Service\Courses\CourseOutline $outline
 * @var bool $instructor
 * @var bool $aiAnalysis
 */
use App\Model\Entity\CourseOutlineItem;

$groups = $outline->groups();
$competencies = $outline->competencies();
$exams = (array)$document->get('course_exams');
$groupNumber = 0;
$entry = function (CourseOutlineItem $item) use ($instructor): string {
    if ($item->type === CourseOutlineItem::ACTIVITY) {
        $activity = $item->get('learning_activity');
        if ($activity === null) {
            return '';
        }
        $title = $instructor
            ? $this->Html->link((string)$activity->get('title'), ['controller' => 'LearningActivities', 'action' => 'view', $activity->get('id')])
            : h((string)$activity->get('title'));
        $details = array_filter([
            $activity->get('performance_environment') ? $this->Competency->environment($activity->get('performance_environment')) : '',
            $activity->get('delivery_minutes') !== null ? h($this->Ui->duration((int)$activity->get('delivery_minutes'))) : '',
        ]);

        return '<i class="bi bi-easel text-body-secondary" aria-hidden="true"></i> <span class="fw-semibold">' . $title . '</span>'
            . ($details ? ' <span class="small text-body-secondary">' . implode(' · ', $details) . '</span>' : '');
    }
    $object = $item->get('learning_object');
    if ($object === null) {
        return '';
    }

    return '<i class="bi bi-journal-richtext text-body-secondary" aria-hidden="true"></i> '
        . $this->Html->link((string)$object->get('title'), ['controller' => 'LearningObjects', 'action' => 'view', $object->get('id')])
        . ' <span class="small text-body-secondary">' . h((string)$object->get('competency')?->text) . '</span>';
};
?>
<section class="mb-4" id="outline">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Outline')) ?> <?= $this->Ui->helpLink('courses-and-outlines', 'outline') ?></h2>
    <?php if (!$groups) : ?>
        <p class="small text-body-secondary"><?= h(__('The outline is empty.')) ?></p>
    <?php endif; ?>
    <?php foreach ($groups as $group) : ?>
        <?php $time = $outline->groupDeliveryTime($group); ?>
        <div class="mb-3">
            <?php if ($group['group'] !== null) : ?>
                <?php $groupNumber++; [$title, $untranslated] = $group['group']->groupTitle($document->reference_locale); ?>
                <h3 class="h6 mb-1 d-flex flex-wrap gap-2 align-items-baseline">
                    <span><?= h(__('Group {0}:', $groupNumber)) ?> <span<?= $untranslated ? ' lang="' . h(str_replace('_', '-', $document->reference_locale)) . '"' : '' ?>><?= h($title) ?></span></span>
                    <?php if ($untranslated) : ?><span class="badge text-bg-light border fw-normal"><?= h(__('not translated')) ?></span><?php endif; ?>
                    <?php if ($time['minutes'] > 0) : ?><span class="small text-body-secondary fw-normal"><?= h($this->Ui->duration($time['minutes'])) ?></span><?php endif; ?>
                </h3>
            <?php endif; ?>
            <ul class="list-unstyled ms-3 mb-0">
                <?php foreach ($group['entries'] as $line) : ?>
                    <li class="py-1"><?= $entry($line['item']) ?>
                        <?php if ($line['objects']) : ?>
                            <ul class="list-unstyled ms-4">
                                <?php foreach ($line['objects'] as $object) : ?>
                                    <li><?= $entry($object) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</section>

<?php if ($competencies) : ?>
    <section class="mb-4" id="competencies-taught">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Competencies taught')) ?></h2>
        <ul class="small">
            <?php foreach ($competencies as $taught) : ?>
                <li><?= $this->Competency->link($taught['competency']) ?>
                    <?php foreach ($taught['environments'] as $code) : ?>
                        <span class="badge text-bg-light border"><?= h($code) ?></span>
                    <?php endforeach; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if ($instructor) : ?>
    <section class="mb-4" id="exams">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Exams')) ?> <span class="badge text-bg-light border fw-normal small"><?= h(__('Instructors')) ?></span></h2>
        <?php if (!$exams) : ?>
            <p class="small text-body-secondary"><?= h(__('No exams yet.')) ?></p>
        <?php else : ?>
            <ol>
                <?php foreach ($exams as $link) : ?>
                    <?php $exam = $link->get('exam'); ?>
                    <?php if ($exam !== null) : ?>
                        <li><?= $this->Html->link((string)$exam->get('title'), ['controller' => 'Exams', 'action' => 'view', $exam->get('id')]) ?></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($aiAnalysis) : ?>
    <section class="mb-4" id="course-checks" data-busy="<?= h(__('Working…')) ?>">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Checks')) ?> <span class="badge text-bg-light border fw-normal small"><i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('AI')) ?></span> <?= $this->Ui->helpLink('courses-and-outlines', 'checks') ?></h2>
        <p class="small text-body-secondary"><?= h(__('A model reads the outline and suggests; nothing is changed.')) ?></p>
        <div class="d-flex flex-wrap gap-2 mb-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-course-check="timeframe" data-url="<?= h($this->Url->build(['action' => 'checkTimeframe', $document->id])) ?>"><i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Check the timeframe')) ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-course-check="alignment" data-url="<?= h($this->Url->build(['action' => 'checkAlignment', $document->id])) ?>"><i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Check the alignment')) ?></button>
        </div>
        <div aria-live="polite" id="course-check-result"></div>
        <?= $this->Form->create(null, ['id' => 'course-check-form', 'url' => ['action' => 'view', $document->id]]) ?><?= $this->Form->end() ?>
        <template id="course-check-labels"><?= json_encode([
            'no_duration' => __('Set a planned duration to check the timeframe.'),
            'fits' => __('The activities fit the planned duration ({0} of {1}).'),
            'over' => __('The activities take {0}, {1} more than the planned {2}. Options:'),
            'unknown' => __('Activities without a delivery time are not counted.'),
            'kinds' => [
                'drop' => __('Drop'),
                'move' => __('Move to recruitment or a prerequisite'),
                'lower' => __('Lower a verb or environment'),
                'lengthen' => __('Lengthen the course'),
            ],
            'severities' => ['ok' => __('Aligned'), 'warning' => __('Warning'), 'problem' => __('Problem')],
            'none' => __('The outline teaches no sub-competency yet.'),
            'suggestion' => __('Suggestion:'),
            'failed' => __('The check could not be run. Try again later.'),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></template>
    </section>
    <?= $this->Html->script('course-checks', ['block' => true]) ?>
<?php endif; ?>

<?= $this->element('documents/courses_publications') ?>
