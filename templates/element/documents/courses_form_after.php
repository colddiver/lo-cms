<?php
/**
 * A course's outline and exams. The outline is a list of rows in reading order: groups, learning
 * activities with their learning objects beneath, and learning objects directly in a group. Each
 * row posts `course_outline_items[<i>][...]`; webroot/js/course-outline.js keeps the numbering.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Course $document
 * @var array<string, string> $locales
 * @var array<int, string> $activityOptions
 * @var array<int, list<int>> $activityObjects
 * @var array<int, string> $objectOptions
 * @var array<string, array<int, string>> $outlineLabels
 * @var array<int, string> $examOptions
 * @var list<int> $chosenExamOrder
 * @var array<int, string> $chosenExams
 * @var bool $aiDrafting
 */
use App\Model\Entity\CourseOutlineItem;

$reference = (string)($document->reference_locale ?: array_key_first($locales));
$others = array_diff_key($locales, [$reference => true]);
$items = array_values((array)$document->get('course_outline_items'));
$errors = $document->getError('course_outline_items');
$button = fn(string $action, string $icon, string $label, string $class = 'btn-outline-secondary') => '<button type="button" class="btn btn-sm ' . $class . ' py-0" data-outline-action="' . $action . '" title="' . h($label) . '">'
    . '<i class="bi ' . $icon . '" aria-hidden="true"></i><span class="visually-hidden">' . h($label) . '</span></button>';
$tools = fn(bool $indent) => '<span class="ms-auto d-flex gap-1 flex-shrink-0">'
    . ($indent ? $button('indent', 'bi-text-indent-left', __('Under the activity above / directly in the group')) : '')
    . $button('up', 'bi-arrow-up', __('Move up'))
    . $button('down', 'bi-arrow-down', __('Move down'))
    . $button('remove', 'bi-x-lg', __('Remove'), 'btn-outline-danger')
    . '</span>';
/**
 * One row. Inputs are named for row 0; the script renumbers them.
 */
$row = function (string $type, int $depth, ?int $record, string $label, string $title = '', array $translations = []) use ($tools, $others, $reference): string {
    $field = fn(string $name) => 'course_outline_items[0][' . $name . ']';
    $hidden = '<input type="hidden" name="' . $field('type') . '" value="' . h($type) . '">'
        . '<input type="hidden" name="' . $field('depth') . '" value="' . $depth . '" data-outline-depth>';
    if ($type === CourseOutlineItem::GROUP) {
        $inputs = '<input type="text" class="form-control form-control-sm fw-semibold" name="' . $field('title') . '" value="' . h($title) . '" maxlength="255"'
            . ' aria-label="' . h(__('Group title')) . '" placeholder="' . h(__('Group title')) . '" data-outline-title lang="' . h(str_replace('_', '-', $reference)) . '">';
        foreach ($others as $locale => $name) {
            $inputs .= '<input type="text" class="form-control form-control-sm" name="' . $field('title_translations') . '[' . h($locale) . ']" value="' . h($translations[$locale] ?? '') . '" maxlength="255"'
                . ' aria-label="' . h(__('Group title') . ' · ' . $name) . '" placeholder="' . h($name) . '" lang="' . h(str_replace('_', '-', $locale)) . '" data-outline-translation="' . h($locale) . '">';
        }

        return '<li class="list-group-item list-group-item-secondary d-flex align-items-center gap-2" data-type="group" data-depth="0" draggable="true">'
            . '<i class="bi bi-grip-vertical text-body-secondary" aria-hidden="true"></i>'
            . '<span class="d-flex flex-wrap gap-1 flex-grow-1">' . $inputs . '</span>' . $hidden . $tools(false) . '</li>';
    }
    $key = $type === CourseOutlineItem::ACTIVITY ? 'learning_activity_id' : 'learning_object_id';
    $icon = $type === CourseOutlineItem::ACTIVITY ? 'bi-easel' : 'bi-journal-richtext';
    $hidden .= '<input type="hidden" name="' . $field($key) . '" value="' . h((string)$record) . '" data-outline-record>';

    return '<li class="list-group-item d-flex align-items-center gap-2" data-type="' . h($type) . '" data-depth="' . $depth . '" data-id="' . h((string)$record) . '" draggable="true">'
        . '<i class="bi bi-grip-vertical text-body-secondary" aria-hidden="true"></i>'
        . '<span data-outline-indent><i class="bi ' . $icon . ' text-body-secondary" aria-hidden="true"></i> <span data-outline-text>' . h($label) . '</span></span>'
        . $hidden . $tools($type === CourseOutlineItem::OBJECT) . '</li>';
};
$labels = [
    'learning_activity_id' => $outlineLabels['learning_activity_id'] ?? [],
    'learning_object_id' => $outlineLabels['learning_object_id'] ?? [],
];
?>
<section class="mb-3" id="outline-editor" data-activity-objects="<?= h((string)json_encode($activityObjects)) ?>"
    data-object-labels="<?= h((string)json_encode($objectOptions, JSON_UNESCAPED_UNICODE)) ?>">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Outline')) ?> <?= $this->Ui->helpLink('courses-and-outlines', 'outline-editor') ?></h2>
    <p class="small text-body-secondary"><?= h(__('Groups (modules), the learning activities in each with the learning objects they cover, and learning objects taught directly in a group. Drag a row or use the arrows; an activity moves with its learning objects.')) ?></p>
    <?php if ($errors) : ?>
        <div class="alert alert-danger py-2"><?= h(implode(' ', array_map('strval', (array)$errors))) ?></div>
    <?php endif; ?>
    <div class="row g-2 mb-2">
        <div class="col-lg-4">
            <label class="form-label small" for="outline-group-title"><?= h(__('Group')) ?></label>
            <div class="input-group input-group-sm">
                <input type="text" class="form-control" id="outline-group-title" maxlength="255" placeholder="<?= h(__('Group title')) ?>">
                <button type="button" class="btn btn-outline-primary" data-outline-add="group"><?= h(__('Add')) ?></button>
            </div>
        </div>
        <div class="col-lg-4">
            <label class="form-label small" for="outline-activity"><?= h(__('Learning activity (with its learning objects)')) ?></label>
            <div class="input-group input-group-sm">
                <select class="form-select" id="outline-activity">
                    <option value=""><?= h(__('Choose…')) ?></option>
                    <?php foreach ($activityOptions as $value => $text) : ?>
                        <option value="<?= h((string)$value) ?>"><?= h($text) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-outline-primary" data-outline-add="learning_activity"><?= h(__('Add')) ?></button>
            </div>
        </div>
        <div class="col-lg-4">
            <label class="form-label small" for="outline-object"><?= h(__('Learning object')) ?></label>
            <div class="input-group input-group-sm">
                <select class="form-select" id="outline-object">
                    <option value=""><?= h(__('Choose…')) ?></option>
                    <?php foreach ($objectOptions as $value => $text) : ?>
                        <option value="<?= h((string)$value) ?>"><?= h($text) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-outline-primary" data-outline-add="learning_object"><?= h(__('Add')) ?></button>
            </div>
        </div>
    </div>
    <ol class="list-group small" data-outline-items>
        <?php foreach ($items as $item) : ?>
            <?php
            if ($item->get('type') === CourseOutlineItem::GROUP) {
                echo $row(CourseOutlineItem::GROUP, 0, null, '', (string)$item->get('title'), (array)$item->get('title_translations'));
            } else {
                $key = $item->get('type') === CourseOutlineItem::ACTIVITY ? 'learning_activity_id' : 'learning_object_id';
                $id = (int)$item->get($key);
                echo $row((string)$item->get('type'), (int)$item->get('depth'), $id, $labels[$key][$id] ?? '#' . $id);
            }
            ?>
        <?php endforeach; ?>
    </ol>
    <p class="small text-body-secondary mt-2 mb-0" data-outline-empty <?= $items ? 'hidden' : '' ?>><?= h(__('The outline is empty. Add a group, then the activities and learning objects it holds.')) ?></p>
    <input type="hidden" name="course_outline_items" value="" data-outline-blank <?= $items ? 'disabled' : '' ?>>
    <template data-outline-template="group"><?= $row(CourseOutlineItem::GROUP, 0, null, '') ?></template>
    <template data-outline-template="learning_activity"><?= $row(CourseOutlineItem::ACTIVITY, 1, 0, '') ?></template>
    <template data-outline-template="learning_object"><?= $row(CourseOutlineItem::OBJECT, 1, 0, '') ?></template>
    <?php if ($aiDrafting) : ?>
        <div class="mt-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-course-ai="outline"
                data-url="<?= h($this->Url->build($document->isNew() ? ['action' => 'proposeOutline'] : ['action' => 'proposeOutline', $document->id])) ?>"
                data-confirm="<?= h(__('Replace the outline with the proposal? (Nothing is saved until you save.)')) ?>">
                <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Propose an outline')) ?>
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-course-ai="texts"
                data-url="<?= h($this->Url->build($document->isNew() ? ['action' => 'draftTexts'] : ['action' => 'draftTexts', $document->id])) ?>"
                data-confirm="<?= h(__('Replace the introduction, summary and course standards with a draft?')) ?>">
                <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Draft the course texts')) ?>
            </button>
            <?= $this->Ui->helpLink('courses-and-outlines', 'ai') ?>
            <div class="small text-body-secondary mt-1" aria-live="polite" data-course-ai-result></div>
            <p class="small text-body-secondary mb-0"><?= h(__('An outline is proposed from the learning objects already in it, or from those you pick here:')) ?></p>
            <select class="form-select form-select-sm" id="outline-start" multiple size="5" aria-label="<?= h(__('Learning objects to start from')) ?>">
                <?php foreach ($objectOptions as $value => $text) : ?>
                    <option value="<?= h((string)$value) ?>"><?= h($text) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
</section>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <?= $this->element('documents/ordered_list', [
            'name' => 'course_exams',
            'key' => 'exam_id',
            'label' => __('Exams'),
            'options' => $examOptions,
            'order' => $chosenExamOrder,
            'chosen' => $chosenExams,
            'empty' => __('No exams yet.'),
        ]) ?>
    </div>
</div>
<?= $this->Html->script('course-outline', ['block' => true]) ?>
