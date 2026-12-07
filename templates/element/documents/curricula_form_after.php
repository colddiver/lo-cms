<?php
/**
 * A curriculum's outline: groups, and in each the staffing processes, external training and
 * courses, in order. Each row posts `curriculum_items[<i>][...]`; webroot/js/curriculum-outline.js
 * keeps the numbering.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Curriculum $document
 * @var array<string, string> $locales
 * @var array<string, array<int, string>> $recordOptions
 * @var array<string, array<int, string>> $outlineLabels
 * @var bool $aiDrafting
 */
use App\Model\Entity\CurriculumItem;

$reference = (string)($document->reference_locale ?: array_key_first($locales));
$others = array_diff_key($locales, [$reference => true]);
$items = array_values((array)$document->get('curriculum_items'));
$errors = $document->getError('curriculum_items');
$names = CurriculumItem::typeNames();
$icons = [
    CurriculumItem::STAFFING => 'bi-person-badge',
    CurriculumItem::EXTERNAL => 'bi-building',
    CurriculumItem::COURSE => 'bi-mortarboard',
];
$button = fn(string $action, string $icon, string $label, string $class = 'btn-outline-secondary') => '<button type="button" class="btn btn-sm ' . $class . ' py-0" data-outline-action="' . $action . '" title="' . h($label) . '">'
    . '<i class="bi ' . $icon . '" aria-hidden="true"></i><span class="visually-hidden">' . h($label) . '</span></button>';
$tools = '<span class="ms-auto d-flex gap-1 flex-shrink-0">'
    . $button('up', 'bi-arrow-up', __('Move up'))
    . $button('down', 'bi-arrow-down', __('Move down'))
    . $button('remove', 'bi-x-lg', __('Remove'), 'btn-outline-danger')
    . '</span>';
/**
 * One row. Inputs are named for row 0; the script renumbers them.
 */
$row = function (string $type, ?int $record, string $label, string $title = '', array $translations = []) use ($tools, $others, $reference, $names, $icons): string {
    $field = fn(string $name) => 'curriculum_items[0][' . $name . ']';
    $hidden = '<input type="hidden" name="' . $field('type') . '" value="' . h($type) . '">';
    if ($type === CurriculumItem::GROUP) {
        $inputs = '<input type="text" class="form-control form-control-sm fw-semibold" name="' . $field('title') . '" value="' . h($title) . '" maxlength="255"'
            . ' aria-label="' . h(__('Group title')) . '" placeholder="' . h(__('Group title')) . '" data-outline-title lang="' . h(str_replace('_', '-', $reference)) . '">';
        foreach ($others as $locale => $name) {
            $inputs .= '<input type="text" class="form-control form-control-sm" name="' . $field('title_translations') . '[' . h($locale) . ']" value="' . h($translations[$locale] ?? '') . '" maxlength="255"'
                . ' aria-label="' . h(__('Group title') . ' · ' . $name) . '" placeholder="' . h($name) . '" lang="' . h(str_replace('_', '-', $locale)) . '">';
        }

        return '<li class="list-group-item list-group-item-secondary d-flex align-items-center gap-2" data-type="group" draggable="true">'
            . '<i class="bi bi-grip-vertical text-body-secondary" aria-hidden="true"></i>'
            . '<span class="d-flex flex-wrap gap-1 flex-grow-1">' . $inputs . '</span>' . $hidden . $tools . '</li>';
    }
    $hidden .= '<input type="hidden" name="' . $field(CurriculumItem::RECORDS[$type][0]) . '" value="' . h((string)$record) . '" data-outline-record>';

    return '<li class="list-group-item d-flex align-items-center gap-2" data-type="' . h($type) . '" data-id="' . h((string)$record) . '" draggable="true" style="margin-left: 1.25rem">'
        . '<i class="bi bi-grip-vertical text-body-secondary" aria-hidden="true"></i>'
        . '<span><i class="bi ' . $icons[$type] . ' text-body-secondary" aria-hidden="true"></i> <span class="text-body-secondary">' . h($names[$type]) . ':</span> <span data-outline-text>' . h($label) . '</span></span>'
        . $hidden . $tools . '</li>';
};
$pickers = [
    CurriculumItem::STAFFING => ['curriculum-staffing', __('Staffing process'), __('No staffing process yet.')],
    CurriculumItem::EXTERNAL => ['curriculum-external', __('External training'), __('No external training yet.')],
    CurriculumItem::COURSE => ['curriculum-course', __('Course'), __('No course yet.')],
];
?>
<section class="mb-3" id="curriculum-outline-editor">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Curriculum outline')) ?> <?= $this->Ui->helpLink('curricula-and-coverage', 'outline-editor') ?></h2>
    <p class="small text-body-secondary"><?= h(__('Groups (stages, such as recruitment, initial training, on the job), and in each the staffing processes, external training and courses, in order. Drag a row or use the arrows; a group moves with what it holds.')) ?></p>
    <?php if ($errors) : ?>
        <div class="alert alert-danger py-2"><?= h(implode(' ', array_map('strval', (array)$errors))) ?></div>
    <?php endif; ?>
    <div class="row g-2 mb-2">
        <div class="col-lg-3">
            <label class="form-label small" for="curriculum-group-title"><?= h(__('Group')) ?></label>
            <div class="input-group input-group-sm">
                <input type="text" class="form-control" id="curriculum-group-title" maxlength="255" placeholder="<?= h(__('Group title')) ?>">
                <button type="button" class="btn btn-outline-primary" data-outline-add="group"><?= h(__('Add')) ?></button>
            </div>
        </div>
        <?php foreach ($pickers as $type => [$id, $label, $none]) : ?>
            <div class="col-lg-3">
                <label class="form-label small" for="<?= h($id) ?>"><?= h($label) ?></label>
                <div class="input-group input-group-sm">
                    <select class="form-select" id="<?= h($id) ?>" data-outline-source="<?= h($type) ?>">
                        <option value=""><?= h($recordOptions[$type] ? __('Choose…') : $none) ?></option>
                        <?php foreach ($recordOptions[$type] as $value => $text) : ?>
                            <option value="<?= h((string)$value) ?>"><?= h($text) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-outline-primary" data-outline-add="<?= h($type) ?>"><?= h(__('Add')) ?></button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <ol class="list-group small" data-outline-items>
        <?php foreach ($items as $item) : ?>
            <?php
            if ($item->get('type') === CurriculumItem::GROUP) {
                echo $row(CurriculumItem::GROUP, null, '', (string)$item->get('title'), (array)$item->get('title_translations'));
            } elseif (isset(CurriculumItem::RECORDS[$item->get('type')])) {
                $id = (int)$item->recordId();
                echo $row((string)$item->get('type'), $id, $outlineLabels[$item->get('type')][$id] ?? '#' . $id);
            }
            ?>
        <?php endforeach; ?>
    </ol>
    <p class="small text-body-secondary mt-2 mb-0" data-outline-empty <?= $items ? 'hidden' : '' ?>><?= h(__('The outline is empty. Add a group, then what it holds.')) ?></p>
    <?php if ($aiDrafting) : ?>
        <div class="mt-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-curriculum-draft
                data-url="<?= h($this->Url->build($document->isNew() ? ['action' => 'draftQualification'] : ['action' => 'draftQualification', $document->id])) ?>"
                data-confirm="<?= h(__('Replace the outline with the draft? (Nothing is saved until you save.)')) ?>"
                data-i18n="<?= h((string)json_encode([
                    'working' => __('Drafting…'),
                    'failed' => __('The draft could not be made. Try again.'),
                    'row' => '#',
                    'competency' => __('Competency'),
                    'required' => __('Required'),
                    'provider' => __('Provided by'),
                    'reason' => __('Why'),
                    'gap' => __('nothing yet (a gap)'),
                ])) ?>">
                <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Draft a qualification process')) ?>
            </button>
            <?= $this->Ui->helpLink('curricula-and-coverage', 'ai') ?>
            <div class="small mt-1" aria-live="polite" data-curriculum-draft-result></div>
        </div>
    <?php endif; ?>
    <input type="hidden" name="curriculum_items" value="" data-outline-blank <?= $items ? 'disabled' : '' ?>>
    <template data-outline-template="group"><?= $row(CurriculumItem::GROUP, null, '') ?></template>
    <?php foreach (array_keys(CurriculumItem::RECORDS) as $type) : ?>
        <template data-outline-template="<?= h($type) ?>"><?= $row($type, 0, '') ?></template>
    <?php endforeach; ?>
</section>
<?= $this->Html->script('curriculum-outline', ['block' => true]) ?>
