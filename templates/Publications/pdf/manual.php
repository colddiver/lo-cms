<?php
/**
 * A manual of a course, for dompdf (App\Service\Publications\Publisher). What each manual holds:
 *
 * - Instructor Manual: the course's summary, standards, training standards and schedule; each
 *   activity as "title – environment" with its facts, aim and instructor information; each
 *   learning object with its competency path and instructor information; the competency index
 *   and the exams, every part.
 * - Reference Manual: the summary; activity titles; each learning object's reference information
 *   and included references.
 * - Learner Workbook: the introduction, summary and standards; each activity's aim and workbook
 *   information; each learning object's workbook information.
 *
 * Every element with an `id` gets its page number in `$pages` on the second pass.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Course $course
 * @var list<array{title: string, entries: list<array{activity: \Cake\Datasource\EntityInterface|null, object: \Cake\Datasource\EntityInterface|null, objects: list<\Cake\Datasource\EntityInterface>}>}> $groups
 * @var list<\Cake\Datasource\EntityInterface> $exams
 * @var array<int, list<\Cake\Datasource\EntityInterface>> $references
 * @var array<int, list<string>> $paths
 * @var list<array{node: \App\Model\Entity\Competency, depth: int, objects: list<int>}> $competencies
 * @var string $type
 * @var string $release
 * @var string $locale
 * @var string|null $licence
 * @var array<string, int> $pages
 * @var \Closure(?string, string=, int=): string $markdown
 * @var \Cake\I18n\DateTime $generated
 */
use App\I18n\Locales;
use App\Model\Entity\Publication;

$instructor = $type === Publication::INSTRUCTOR;
$reference = $type === Publication::REFERENCE;
$workbook = $type === Publication::WORKBOOK;
$manual = Publication::typeNames()[$type];
$this->assign('title', trim($course->code . ' ' . $course->title) . ' — ' . $manual);
$page = fn(string $id): string => (string)($pages[$id] ?? 0);

/* Anchors and the table of contents, worked out before anything is written. */
$toc = [['course', 1, __('The course')]];
$firstAnchor = [];
foreach ($groups as $g => $group) {
    $toc[] = ['g' . $g, 1, $group['title'] !== '' ? __('Group {0}: {1}', $g + 1, $group['title']) : __('Outline')];
    foreach ($group['entries'] as $e => $entry) {
        $record = $entry['activity'] ?? $entry['object'];
        $toc[] = ['g' . $g . '-' . $e, 2, (string)$record?->get('title')];
        if ($entry['object'] !== null) {
            $firstAnchor[(int)$entry['object']->get('id')] ??= 'g' . $g . '-' . $e;
        }
        foreach ($entry['objects'] as $o => $object) {
            if (!$reference) {
                $toc[] = ['g' . $g . '-' . $e . '-' . $o, 3, (string)$object->get('title')];
            }
            $firstAnchor[(int)$object->get('id')] ??= 'g' . $g . '-' . $e . '-' . $o;
        }
    }
}
if ($instructor && $competencies) {
    $toc[] = ['competency-index', 1, __('Competency index')];
}
if ($instructor && $exams) {
    $toc[] = ['exams', 1, __('Exams')];
    foreach ($exams as $x => $exam) {
        $toc[] = ['exam-' . $x, 2, (string)$exam->get('title')];
    }
}

/* A rich-text field with a small heading, when it has text. */
$field = function ($document, string $name, string $label, string $source, string $heading = 'div') use ($markdown): string {
    $html = $markdown((string)$document->get($name), $source, (int)$document->get('id'));
    if ($html === '') {
        return '';
    }

    return match ($heading) {
        'none' => '',
        'div' => '<div class="label">' . h($label) . '</div>',
        default => '<' . $heading . '>' . h($label) . '</' . $heading . '>',
    } . $html;
};
$printed = [];
$object = function ($lo, string $id, string $tag) use ($instructor, $reference, $workbook, $paths, $references, $field, &$printed, $page): string {
    $out = '<' . $tag . ' id="' . h($id) . '">' . h((string)$lo->get('title')) . '</' . $tag . '>';
    if ($instructor) {
        $competency = $lo->get('competency');
        if (!empty($paths[(int)$lo->get('id')])) {
            $out .= '<div class="path">' . h(implode(' › ', $paths[(int)$lo->get('id')])) . '</div>';
        }
        if ($competency !== null) {
            $out .= '<p class="competency">' . h((string)$competency->text) . '</p>';
        }
        $out .= $field($lo, 'instructor_information', __('Instructor information'), 'LearningObjects');
    } elseif ($reference) {
        $out .= $field($lo, 'reference_information', __('Reference information'), 'LearningObjects');
        foreach ($references[(int)$lo->get('id')] ?? [] as $document) {
            $anchor = 'reference-' . $document->get('id');
            if (isset($printed[$anchor])) {
                // A reference shared by several learning objects is printed once.
                $out .= '<p class="muted">' . h(__('See “{0}”, page {1}.', (string)$document->get('title'), $page($anchor))) . '</p>';
                continue;
            }
            $printed[$anchor] = true;
            $out .= '<h4 id="' . h($anchor) . '">' . h((string)$document->get('title')) . '</h4>'
                . $field($document, 'content', '', 'ReferenceDocuments', 'none');
        }
    } elseif ($workbook) {
        $out .= $field($lo, 'workbook_information', __('Learner workbook information'), 'LearningObjects');
    }

    return $out;
};
?>
<div class="cover">
    <div class="code"><?= h((string)$course->code) ?></div>
    <div class="title"><?= h((string)$course->title) ?></div>
    <div class="manual"><?= h($manual) ?></div>
    <table class="facts">
        <tr><th><?= h(__('Release')) ?></th><td><?= h(Publication::releaseNames()[$release]) ?></td></tr>
        <tr><th><?= h(__('Language')) ?></th><td><?= h(Locales::active()[$locale] ?? $locale) ?></td></tr>
        <tr><th><?= h(__('Generated')) ?></th><td><?= h($generated->i18nFormat('yyyy-MM-dd HH:mm') . ' UTC') ?></td></tr>
    </table>
</div>
<?php if ($licence !== null) : ?>
    <div class="licence"><?= $licence ?></div>
<?php endif; ?>

<h1 id="contents"><?= h(__('Contents')) ?></h1>
<div class="toc">
    <?php foreach ($toc as [$id, $level, $text]) : ?>
        <div class="l<?= $level ?>"><span class="n"><?= h($page($id)) ?></span><?= h($text) ?></div>
    <?php endforeach; ?>
</div>

<h1 id="course"><?= h(__('The course')) ?></h1>
<table class="facts">
    <tr><th><?= h(__('Code')) ?></th><td><?= h((string)$course->code) ?></td></tr>
    <tr><th><?= h(__('Title')) ?></th><td><?= h((string)$course->title) ?></td></tr>
    <?php if ($course->duration_minutes !== null) : ?>
        <tr><th><?= h(__('Planned duration')) ?></th><td><?= h($this->Ui->duration((int)$course->duration_minutes)) ?></td></tr>
    <?php endif; ?>
</table>
<?php
$courseFields = match ($type) {
    Publication::INSTRUCTOR => ['summary' => __('Summary'), 'course_standards' => __('Course standards'), 'training_standards' => __('Course training standards'), 'schedule' => __('Schedule')],
    Publication::REFERENCE => ['summary' => __('Summary')],
    default => ['introduction' => __('Introduction'), 'summary' => __('Summary'), 'course_standards' => __('Course standards')],
};
foreach ($courseFields as $name => $label) {
    echo $field($course, $name, $label, 'Courses', 'h2');
}
?>

<?php foreach ($groups as $g => $group) : ?>
    <h1 id="g<?= $g ?>"><?= h($group['title'] !== '' ? __('Group {0}: {1}', $g + 1, $group['title']) : __('Outline')) ?></h1>
    <?php foreach ($group['entries'] as $e => $entry) : ?>
        <?php $anchor = 'g' . $g . '-' . $e; ?>
        <?php if ($entry['activity'] !== null) : ?>
            <?php
            $activity = $entry['activity'];
            $environment = $activity->get('performance_environment');
            $heading = (string)$activity->get('title');
            if ($instructor && $environment !== null) {
                $heading .= ' – ' . $environment->get('name');
            }
            ?>
            <h2 id="<?= $anchor ?>"><?= h($heading) ?></h2>
            <?php if ($instructor) : ?>
                <?php
                $strategies = array_map(fn($s) => ($s->get('parent_lookup') ? $s->get('parent_lookup')->get('name') . ' › ' : '') . $s->get('name'), (array)$activity->get('strategies'));
                $resources = array_map(fn($r) => (string)$r->get('name'), (array)$activity->get('resources'));
                ?>
                <table class="facts">
                    <?php if ($activity->get('delivery_minutes') !== null) : ?>
                        <tr><th><?= h(__('Delivery time')) ?></th><td><?= h($this->Ui->duration((int)$activity->get('delivery_minutes'))) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($strategies) : ?>
                        <tr><th><?= h(__('Learning strategies')) ?></th><td><?= h(implode('; ', $strategies)) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($resources) : ?>
                        <tr><th><?= h(__('Resources')) ?></th><td><?= h(implode(', ', $resources)) ?></td></tr>
                    <?php endif; ?>
                </table>
                <?= $field($activity, 'aim', __('Aim'), 'LearningActivities') ?>
                <?= $field($activity, 'instructor_information', __('Instructor information'), 'LearningActivities') ?>
            <?php elseif ($workbook) : ?>
                <?= $field($activity, 'aim', __('Aim'), 'LearningActivities') ?>
                <?= $field($activity, 'workbook_information', __('Learner workbook information'), 'LearningActivities') ?>
            <?php endif; ?>
            <?php foreach ($entry['objects'] as $o => $lo) : ?>
                <?= $object($lo, $anchor . '-' . $o, 'h3') ?>
            <?php endforeach; ?>
        <?php elseif ($entry['object'] !== null) : ?>
            <?= $object($entry['object'], $anchor, 'h2') ?>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endforeach; ?>

<?php if ($instructor && $competencies) : ?>
    <h1 id="competency-index"><?= h(__('Competency index')) ?></h1>
    <p class="muted small"><?= h(__('The competencies this course teaches, in the order of the competency hierarchy, with the page of each learning object.')) ?></p>
    <div class="index">
        <?php foreach ($competencies as $entry) : ?>
            <?php
            $numbers = array_filter(array_map(fn($id) => isset($firstAnchor[$id]) ? $page($firstAnchor[$id]) : '', $entry['objects']));
            ?>
            <div class="d<?= $entry['depth'] ?>">
                <?php if ($numbers) : ?><span class="n"><?= h(implode(', ', array_unique($numbers))) ?></span><?php endif; ?>
                <?= h((string)$entry['node']->text) ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($instructor && $exams) : ?>
    <h1 id="exams"><?= h(__('Exams')) ?></h1>
    <?php foreach ($exams as $x => $exam) : ?>
        <h2 id="exam-<?= $x ?>"<?= $x > 0 ? ' class="part"' : '' ?>><?= h((string)$exam->get('title')) ?></h2>
        <?php foreach (['learner_copy' => __('Learner copy'), 'answer_sheet' => __('Answer sheet'), 'answer_key' => __('Answer key'), 'marking_guide' => __('Marking guide')] as $name => $label) : ?>
            <?= $field($exam, $name, $label, 'Exams', 'h3') ?>
        <?php endforeach; ?>
    <?php endforeach; ?>
<?php endif; ?>
