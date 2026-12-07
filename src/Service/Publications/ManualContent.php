<?php
declare(strict_types=1);

namespace App\Service\Publications;

use App\I18n\Locales;
use App\Model\Behavior\RevisionsBehavior;
use App\Model\Behavior\TranslationStatusBehavior;
use App\Model\Entity\Competency;
use App\Model\Entity\Publication;
use App\Model\Table\AttachmentsTable;
use App\Model\Table\CompetenciesTable;
use App\Model\Table\DocumentsTable;
use App\Policy\AccessPolicy;
use App\Service\Courses\CourseOutline;
use App\Service\Reviews\Reviews;
use Cake\Datasource\EntityInterface;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * What goes into one manual of a course, read in the current locale: the course, its outline as a
 * tree, the included references, the exams and the competency index (Instructor Manual), the bill
 * of material (each document and its revision) and the warnings (text not translated into the
 * manual's language, translations outdated or awaiting review, retired documents).
 *
 * Read with I18n's locale set to the manual's language; the publisher does that.
 *
 * An official manual prints each document's approved revision (App\Service\Reviews\Reviews):
 * its title and texts, in the manual's language, come from that revision's snapshot; what links
 * documents together (the outline, a learning object's competency) is read as it is now. A
 * document never approved is printed as it is, and the warnings say so, as they do when a newer
 * revision than the approved one exists.
 */
class ManualContent
{
    use LocatorAwareTrait;

    /**
     * @var list<array{source: string, foreign_key: int, title: string, revision: int|null}>
     */
    private array $items = [];

    /**
     * @var list<string>
     */
    private array $warnings = [];

    /**
     * @var array<string, true>
     */
    private array $seen = [];

    /**
     * Whether approved revisions are printed.
     */
    private bool $official = false;

    /**
     * @param int $courseId Course
     * @param string $type Publication::INSTRUCTOR, REFERENCE or WORKBOOK
     * @param bool $official An official release: approved revisions
     * @return array<string, mixed> course, groups, exams, references, attachments, paths, competencies, items, warnings
     */
    public function build(int $courseId, string $type, bool $official = false): array
    {
        $this->official = $official;
        $this->items = [];
        $this->warnings = [];
        $this->seen = [];
        $locale = I18n::getLocale();
        $objectContain = ['Competencies' => ['Verbs']];
        if ($type === Publication::REFERENCE) {
            $objectContain['LearningObjectReferences'] = ['ReferenceDocuments'];
        }
        /** @var \App\Model\Entity\Course $course */
        $course = $this->fetchTable('Courses')->get($courseId, contain: [
            'Units',
            'CourseOutlineItems' => [
                'LearningActivities' => ['PerformanceEnvironments', 'Strategies' => ['ParentLookups'], 'Resources'],
                'LearningObjects' => $objectContain,
            ],
            'CourseExams' => ['Exams'],
        ]);
        $this->add('Courses', $course, __('Course'));

        $groups = [];
        $objects = [];
        foreach ((new CourseOutline($course))->groups() as $group) {
            $title = '';
            if ($group['group'] !== null) {
                [$title, $untranslated] = $group['group']->groupTitle((string)$course->reference_locale, $locale);
                if ($untranslated) {
                    $this->warnings[] = __('The title of the group “{0}” is not translated.', $title);
                }
            }
            $entries = [];
            foreach ($group['entries'] as $entry) {
                $activity = $entry['item']->get('learning_activity');
                $object = $entry['item']->get('learning_object');
                $under = [];
                foreach ($entry['objects'] as $row) {
                    if ($row->get('learning_object') !== null) {
                        $under[] = $row->get('learning_object');
                    }
                }
                if ($activity !== null) {
                    $this->add('LearningActivities', $activity, __('Learning activity'));
                } elseif ($object === null) {
                    continue;
                }
                foreach ($object !== null ? [$object] : $under as $lo) {
                    $this->add('LearningObjects', $lo, __('Learning object'));
                    $objects[(int)$lo->get('id')] = $lo;
                }
                $entries[] = ['activity' => $activity, 'object' => $object, 'objects' => $under];
            }
            $groups[] = ['title' => $title, 'entries' => $entries];
        }

        $references = [];
        if ($type === Publication::REFERENCE) {
            foreach ($objects as $id => $lo) {
                foreach ((array)$lo->get('learning_object_references') as $link) {
                    $reference = $link->get('reference_document');
                    if ($reference !== null && $reference->get('active')) {
                        $this->add('ReferenceDocuments', $reference, __('Reference'));
                        $references[$id][] = $reference;
                    }
                }
            }
        }

        $exams = [];
        if ($type === Publication::INSTRUCTOR) {
            foreach ((array)$course->get('course_exams') as $link) {
                $exam = $link->get('exam');
                if ($exam !== null) {
                    $this->add('Exams', $exam, __('Exam'));
                    $exams[] = $exam;
                }
            }
        }

        return [
            'course' => $course,
            'groups' => $groups,
            'exams' => $exams,
            'references' => $references,
            'attachments' => $this->attachments(),
            'paths' => $type === Publication::INSTRUCTOR ? $this->paths($objects) : [],
            'competencies' => $type === Publication::INSTRUCTOR ? $this->competencyIndex($objects) : [],
            'items' => $this->items,
            'warnings' => array_values(array_unique($this->warnings)),
        ];
    }

    /**
     * A document in the bill of material (once), with its warnings.
     *
     * @param string $source Table alias
     * @param \Cake\Datasource\EntityInterface $document Document read in the current locale
     * @param string $kind Its type, for the warnings
     * @return void
     */
    private function add(string $source, EntityInterface $document, string $kind): void
    {
        $id = (int)$document->get('id');
        if (isset($this->seen[$source . ':' . $id])) {
            return;
        }
        $this->seen[$source . ':' . $id] = true;
        $revision = $this->fetchTable('Revisions')->find()
            ->select(['number'])
            ->where(['source' => $source, 'foreign_key' => (string)$id, 'status' => RevisionsBehavior::STATUS_PUBLISHED])
            ->orderByDesc('number')
            ->first();
        $printed = $revision !== null ? (int)$revision->get('number') : null;
        if ($this->official) {
            $approved = (new Reviews(new AccessPolicy(), null, null))->approvedRevisions($source, [$id])[$id] ?? null;
            if ($approved === null) {
                $this->warnings[] = __('{0} “{1}” has never been approved; its latest revision is printed.', $kind, (string)$document->get('title'));
            } elseif ($approved !== $printed) {
                $this->warnings[] = __(
                    '{0} “{1}”: revision {2} is not approved; the approved revision {3} is printed.',
                    $kind,
                    (string)$document->get('title'),
                    (string)$printed,
                    (string)$approved,
                );
                $this->useRevision($source, $document, $approved);
                $printed = $approved;
            }
        }
        $title = (string)$document->get('title');
        $this->items[] = [
            'source' => $source,
            'foreign_key' => $id,
            'title' => $title,
            'revision' => $printed,
        ];
        $language = Locales::active()[I18n::getLocale()] ?? I18n::getLocale();
        if ($document->get('_untranslated')) {
            $this->warnings[] = __('{0} “{1}” is not translated into {2}; its reference text is used.', $kind, $title, $language);
        } elseif ($document->get('translation_status') === TranslationStatusBehavior::OUTDATED) {
            $this->warnings[] = __('{0} “{1}”: the translation is outdated.', $kind, $title);
        } elseif ($document->get('translation_status') === TranslationStatusBehavior::REVIEW) {
            $this->warnings[] = __('{0} “{1}”: the machine translation has not been reviewed.', $kind, $title);
        }
        if ($document->has('active') && !$document->get('active')) {
            $this->warnings[] = __('{0} “{1}” is retired.', $kind, $title);
        }
    }

    /**
     * Put a revision's title and texts, in the current locale, in place of the document's; the
     * reference text where that revision has no translation (flagged `_untranslated`). The
     * translation status read with the document belongs to its newer text, so it is cleared.
     *
     * @param string $source Table alias
     * @param \Cake\Datasource\EntityInterface $document Document read in the current locale
     * @param int $number Revision
     * @return void
     */
    private function useRevision(string $source, EntityInterface $document, int $number): void
    {
        $table = $this->fetchTable($source);
        assert($table instanceof DocumentsTable);
        $data = $table->revisions()->getRevision((int)$document->get('id'), $number)->data();
        $locale = I18n::getLocale();
        $translation = $locale === ($data['reference_locale'] ?? null) ? null : (array)($data['_translations'][$locale] ?? []);
        $untranslated = false;
        foreach ($table->translatedFields() as $field) {
            $reference = $data[$field] ?? null;
            $value = $translation === null ? $reference : ($translation[$field] ?? null);
            if (($value === null || $value === '') && $reference !== null && $reference !== '') {
                $value = $reference;
                $untranslated = $translation !== null;
            }
            $document->set($field, $value);
        }
        $document->set('_untranslated', $untranslated);
        $document->set('translation_status', null);
        $document->setDirty('_untranslated', false);
    }

    /**
     * Attachments of every document in the manual, by source and id.
     *
     * @return array<string, array<int, list<\Cake\Datasource\EntityInterface>>>
     */
    private function attachments(): array
    {
        $out = [];
        /** @var \App\Model\Table\AttachmentsTable $table */
        $table = $this->fetchTable('Attachments');
        foreach ($this->items as $item) {
            $source = $item['source'];
            if (!in_array($source, AttachmentsTable::SOURCES, true)) {
                continue;
            }
            $out[$source][$item['foreign_key']] = $table->forDocument($source, $item['foreign_key'])->all()->toList();
        }

        return $out;
    }

    /**
     * The competency path (area to specific competency) of each learning object.
     *
     * @param array<int, \Cake\Datasource\EntityInterface> $objects Learning objects by id
     * @return array<int, list<string>>
     */
    private function paths(array $objects): array
    {
        /** @var \App\Model\Table\CompetenciesTable $competencies */
        $competencies = $this->fetchTable('Competencies');
        $paths = [];
        foreach ($objects as $id => $lo) {
            if ($lo->get('competency_id')) {
                $paths[$id] = array_map(fn(Competency $c) => $c->text, $competencies->ancestors((int)$lo->get('competency_id')));
            }
        }

        return $paths;
    }

    /**
     * The course's competencies as a tree, in hierarchy order: each node with its depth and, for
     * a sub-competency, the learning objects that teach it.
     *
     * @param array<int, \Cake\Datasource\EntityInterface> $objects Learning objects by id
     * @return list<array{node: \App\Model\Entity\Competency, depth: int, objects: list<int>}>
     */
    private function competencyIndex(array $objects): array
    {
        $taught = [];
        foreach ($objects as $id => $lo) {
            if ($lo->get('competency_id')) {
                $taught[(int)$lo->get('competency_id')][] = $id;
            }
        }
        if ($taught === []) {
            return [];
        }
        /** @var \App\Model\Table\CompetenciesTable $table */
        $table = $this->fetchTable('Competencies');
        $ids = array_keys($taught);
        foreach (array_keys($taught) as $id) {
            foreach ($table->ancestors($id) as $ancestor) {
                $ids[] = (int)$ancestor->id;
            }
        }
        $depths = [CompetenciesTable::AREA => 0, CompetenciesTable::GENERAL => 1, CompetenciesTable::SPECIFIC => 2, CompetenciesTable::SUB => 3];
        $index = [];
        $nodes = $table->find()->contain(['Verbs'])->where(['Competencies.id IN' => array_unique($ids)])->orderByAsc('lft')->all();
        foreach ($nodes as $node) {
            assert($node instanceof Competency);
            $index[] = ['node' => $node, 'depth' => $depths[(string)$node->get('level')] ?? 0, 'objects' => $taught[(int)$node->id] ?? []];
        }

        return $index;
    }
}
