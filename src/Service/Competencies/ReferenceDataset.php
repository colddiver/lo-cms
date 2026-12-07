<?php
declare(strict_types=1);

namespace App\Service\Competencies;

use App\I18n\Locales;
use App\Model\Table\DocumentsTable;
use Cake\ORM\Locator\LocatorAwareTrait;
use RuntimeException;

/**
 * The invented reference dataset, Floor Fire Warden (config/seed/reference): its hierarchy and two
 * competency tables ({@see load()}), and its courseware ({@see loadCourseware()}): references,
 * learning objects, learning activities, an exam and a course, in English and French. Optional; loaded with
 * `bin/cake setup --reference-data`. Loading it again changes nothing: the hierarchy is imported by
 * key, tables that exist are left alone, and courseware is added only while there is none.
 */
class ReferenceDataset
{
    use LocatorAwareTrait;

    /**
     * @param string $dir Dataset directory
     */
    public function __construct(private readonly string $dir = CONFIG . 'seed' . DS . 'reference' . DS)
    {
    }

    /**
     * @return array{competencies: int, tables: int}
     */
    public function load(): array
    {
        $import = (new HierarchyImporter())
            ->read((string)file_get_contents($this->dir . 'hierarchy.json'), 'json')
            ->apply(__('Reference dataset'));
        if ($import['errors']) {
            throw new RuntimeException('Reference hierarchy: ' . implode(' ', $import['errors']));
        }

        $data = json_decode((string)file_get_contents($this->dir . 'tables.json'), true, 32, JSON_THROW_ON_ERROR);
        $tables = $this->fetchTable('CompetencyTables');
        $competencies = $this->fetchTable('Competencies')->find('list', keyField: 'key', valueField: 'id')->toArray();
        $environments = $this->fetchTable('PerformanceEnvironments')->find('list', keyField: 'code', valueField: 'id')->toArray();
        $reference = Locales::match('en') ?? Locales::default();
        $created = 0;
        foreach ($data['tables'] as $row) {
            if ($tables->exists(['key' => $row['key']])) {
                continue;
            }
            $fields = ['key' => $row['key'], 'owner' => $row['owner'], 'reference_locale' => $reference, 'competency_table_items' => []];
            $translations = [];
            foreach (['title', 'job', 'description'] as $field) {
                foreach ($row[$field] as $language => $text) {
                    $locale = Locales::match($language);
                    if ($locale === $reference) {
                        $fields[$field] = $text;
                    } elseif ($locale !== null) {
                        $translations[$locale][$field] = $text;
                    }
                }
            }
            foreach ($row['items'] as [$key, $code]) {
                $fields['competency_table_items'][] = [
                    'competency_id' => $competencies[$key] ?? throw new RuntimeException("Reference table {$row['key']}: no competency {$key}."),
                    'performance_environment_id' => $environments[$code]
                        ?? throw new RuntimeException("Reference table {$row['key']}: no environment {$code}."),
                ];
            }
            $entity = $tables->newEntity($fields + ['_translations' => $translations], ['associated' => ['CompetencyTableItems']]);
            $tables->saveOrFail($entity, ['revisionComment' => __('Reference dataset')]);
            $created++;
        }

        return ['competencies' => $import['create'], 'tables' => $created];
    }

    /**
     * The courseware, once the hierarchy is in (it links to sub-competencies by key). Documents
     * have no key to match them by, so the references, learning objects, activities and exams are
     * added only while there are none; the course is added while there is no course, linked to
     * those documents found by their English title when they were loaded before; the staffing
     * process, external training and curriculum while there are none of them.
     *
     * @return array{references: int, learning_objects: int, learning_activities: int, exams: int, courses: int, staffing_processes: int, external_trainings: int, curricula: int}
     */
    public function loadCourseware(): array
    {
        $tables = [
            'references' => $this->fetchTable('ReferenceDocuments'),
            'learning_objects' => $this->fetchTable('LearningObjects'),
            'learning_activities' => $this->fetchTable('LearningActivities'),
            'exams' => $this->fetchTable('Exams'),
        ];
        $counts = array_map(fn() => 0, $tables) + ['courses' => 0];
        $data = json_decode((string)file_get_contents($this->dir . 'courseware.json'), true, 32, JSON_THROW_ON_ERROR);
        $reference = Locales::match('en') ?? Locales::default();
        $unit = $this->fetchTable('Units')->find()->where(['key' => $data['unit']])->firstOrFail()->get('id');
        $find = function (array $list, string $key, string $what): int {
            return (int)($list[$key] ?? throw new RuntimeException("Reference courseware: no {$what} {$key}."));
        };
        $exists = false;
        foreach ($tables as $table) {
            $exists = $exists || $table->find()->count() > 0;
        }
        $ids = $exists ? $this->existingIds($data, $tables) : $this->addDocuments($data, $tables, $reference, (int)$unit, $find, $counts);
        if ($ids !== null && $this->fetchTable('Courses')->find()->count() === 0) {
            $this->addCourses($data, $ids, $reference, (int)$unit, $find, $counts);
        }

        return $counts + $this->addCurricula($data, $reference, (int)$unit, $find);
    }

    /**
     * Add the courses.
     *
     * @param array<string, mixed> $data Dataset
     * @param array<string, int> $ids Document ids by key
     * @param string $reference Reference locale
     * @param int $unit Owning unit
     * @param callable $find Key lookup that fails loudly
     * @param array<string, int> $counts Counts, updated
     * @return void
     */
    private function addCourses(array $data, array $ids, string $reference, int $unit, callable $find, array &$counts): void
    {
        /** @var \App\Model\Table\CoursesTable $courses */
        $courses = $this->fetchTable('Courses');
        $codes = [];
        foreach ($data['courses'] ?? [] as $row) {
            [$fields, $translations] = $this->texts($courses, $row, $reference);
            $fields += [
                'code' => $row['code'],
                'duration_minutes' => $row['duration_minutes'] ?? null,
                'reference_locale' => $reference,
                'units' => ['_ids' => [$unit]],
                'prerequisites' => ['_ids' => array_map(fn($code) => $find($codes, $code, 'course'), $row['prerequisites'] ?? [])],
                'course_exams' => array_map(fn($key) => ['exam_id' => $find($ids, $key, 'exam')], $row['exams'] ?? []),
                'course_outline_items' => [],
            ];
            foreach ($row['outline'] as $line) {
                if (isset($line['group'])) {
                    $title = ['type' => 'group', 'title' => '', 'title_translations' => []];
                    foreach ($line['group'] as $language => $text) {
                        $locale = Locales::match($language);
                        if ($locale === $reference) {
                            $title['title'] = $text;
                        } elseif ($locale !== null) {
                            $title['title_translations'][$locale] = $text;
                        }
                    }
                    $fields['course_outline_items'][] = $title;
                } elseif (isset($line['activity'])) {
                    $activity = $find($ids, $line['activity'], 'learning activity');
                    $fields['course_outline_items'][] = ['type' => 'learning_activity', 'learning_activity_id' => $activity];
                    foreach ($line['objects'] ?? [] as $key) {
                        $object = $find($ids, $key, 'learning object');
                        $fields['course_outline_items'][] = ['type' => 'learning_object', 'depth' => 2, 'learning_object_id' => $object];
                    }
                } else {
                    $object = $find($ids, $line['object'], 'learning object');
                    $fields['course_outline_items'][] = ['type' => 'learning_object', 'depth' => 1, 'learning_object_id' => $object];
                }
            }
            $entity = $courses->newEntity($fields + ['_translations' => $translations], [
                'associated' => ['Units', 'Prerequisites', 'CourseExams', 'CourseOutlineItems'],
            ]);
            $courses->saveOrFail($entity, ['revisionComment' => __('Reference dataset')]);
            $codes[$row['code']] = (int)$entity->get('id');
            $counts['courses']++;
        }
    }

    /**
     * Add the staffing processes, external training and curricula, while there are none of any.
     * A curriculum finds its competency table by key and its courses by code.
     *
     * @param array<string, mixed> $data Dataset
     * @param string $reference Reference locale
     * @param int $unit Owning unit
     * @param callable $find Key lookup that fails loudly
     * @return array{staffing_processes: int, external_trainings: int, curricula: int}
     */
    private function addCurricula(array $data, string $reference, int $unit, callable $find): array
    {
        $counts = ['staffing_processes' => 0, 'external_trainings' => 0, 'curricula' => 0];
        $tables = [
            'staffing_processes' => $this->fetchTable('StaffingProcesses'),
            'external_trainings' => $this->fetchTable('ExternalTrainings'),
            'curricula' => $this->fetchTable('Curricula'),
        ];
        foreach ($tables as $table) {
            if ($table->find()->count() > 0) {
                return $counts;
            }
        }
        $competencies = $this->fetchTable('Competencies')->find('list', keyField: 'key', valueField: 'id')->toArray();
        $environments = $this->fetchTable('PerformanceEnvironments')->find('list', keyField: 'code', valueField: 'id')->toArray();
        $ids = [];
        foreach (['staffing_processes', 'external_trainings'] as $type) {
            $table = $tables[$type];
            assert($table instanceof DocumentsTable);
            foreach ($data[$type] ?? [] as $row) {
                [$fields, $translations] = $this->texts($table, $row, $reference);
                $fields += [
                    'reference_locale' => $reference,
                    'units' => ['_ids' => [$unit]],
                    'provider' => $row['provider'] ?? null,
                    'covered_competencies' => array_map(fn(array $pair) => [
                        'competency_id' => $find($competencies, $pair[0], 'competency'),
                        'performance_environment_id' => $find($environments, $pair[1], 'environment'),
                    ], $row['competencies'] ?? []),
                ];
                if ($type === 'staffing_processes') {
                    unset($fields['provider']);
                }
                $entity = $table->newEntity($fields + ['_translations' => $translations], ['associated' => ['Units', 'CoveredCompetencies']]);
                $table->saveOrFail($entity, ['revisionComment' => __('Reference dataset')]);
                $ids[$type][$row['key']] = (int)$entity->get('id');
                $counts[$type]++;
            }
        }
        $courses = $this->fetchTable('Courses')->find('list', keyField: 'code', valueField: 'id')->toArray();
        $competencyTables = $this->fetchTable('CompetencyTables')->find('list', keyField: 'key', valueField: 'id')->toArray();
        $curricula = $tables['curricula'];
        assert($curricula instanceof DocumentsTable);
        foreach ($data['curricula'] ?? [] as $row) {
            [$fields, $translations] = $this->texts($curricula, $row, $reference);
            $fields += [
                'reference_locale' => $reference,
                'units' => ['_ids' => [$unit]],
                'competency_table_id' => $find($competencyTables, $row['table'], 'competency table'),
                'curriculum_items' => [],
            ];
            foreach ($row['outline'] as $line) {
                if (isset($line['group'])) {
                    $item = ['type' => 'group', 'title' => '', 'title_translations' => []];
                    foreach ($line['group'] as $language => $text) {
                        $locale = Locales::match($language);
                        if ($locale === $reference) {
                            $item['title'] = $text;
                        } elseif ($locale !== null) {
                            $item['title_translations'][$locale] = $text;
                        }
                    }
                } elseif (isset($line['staffing'])) {
                    $id = $find($ids['staffing_processes'] ?? [], $line['staffing'], 'staffing process');
                    $item = ['type' => 'staffing_process', 'staffing_process_id' => $id];
                } elseif (isset($line['external'])) {
                    $id = $find($ids['external_trainings'] ?? [], $line['external'], 'external training');
                    $item = ['type' => 'external_training', 'external_training_id' => $id];
                } else {
                    $item = ['type' => 'course', 'course_id' => $find($courses, $line['course'], 'course')];
                }
                $fields['curriculum_items'][] = $item;
            }
            $entity = $curricula->newEntity($fields + ['_translations' => $translations], ['associated' => ['Units', 'CurriculumItems']]);
            $curricula->saveOrFail($entity, ['revisionComment' => __('Reference dataset')]);
            $counts['curricula']++;
        }

        return $counts;
    }

    /**
     * Add the references, learning objects, activities and exams.
     *
     * @param array<string, mixed> $data Dataset
     * @param array<string, \Cake\ORM\Table> $tables Tables by dataset key
     * @param string $reference Reference locale
     * @param int $unit Owning unit
     * @param callable $find Key lookup that fails loudly
     * @param array<string, int> $counts Counts, updated
     * @return array<string, int> Ids by key
     */
    private function addDocuments(array $data, array $tables, string $reference, int $unit, callable $find, array &$counts): array
    {
        $competencies = $this->fetchTable('Competencies')->find('list', keyField: 'key', valueField: 'id')->toArray();
        $environments = $this->fetchTable('PerformanceEnvironments')->find('list', keyField: 'code', valueField: 'id')->toArray();
        $lookups = [];
        foreach ($this->fetchTable('Lookups')->find()->select(['id', 'type', 'key'])->all() as $lookup) {
            $lookups[$lookup->get('type')][$lookup->get('key')] = $lookup->get('id');
        }
        $ids = [];
        foreach ($tables as $type => $table) {
            assert($table instanceof DocumentsTable);
            foreach ($data[$type] as $row) {
                [$fields, $translations] = $this->texts($table, $row, $reference);
                $fields += ['reference_locale' => $reference, 'units' => ['_ids' => [$unit]]];
                $associated = ['Units'];
                if (isset($row['competency'])) {
                    $fields['competency_id'] = $find($competencies, $row['competency'], 'competency');
                }
                if ($type === 'learning_objects') {
                    $fields['learning_object_references'] = array_map(
                        fn($key) => ['reference_document_id' => $find($ids, $key, 'reference')],
                        $row['references'],
                    );
                    $associated[] = 'LearningObjectReferences';
                } elseif ($type === 'learning_activities') {
                    $fields['performance_environment_id'] = $find($environments, $row['environment'], 'environment');
                    $fields['delivery_minutes'] = $row['delivery_minutes'];
                    $fields['strategies'] = ['_ids' => array_map(fn($key) => $find($lookups['learning_strategy'] ?? [], $key, 'strategy'), $row['strategies'])];
                    $fields['resources'] = ['_ids' => array_map(fn($key) => $find($lookups['resource'] ?? [], $key, 'resource'), $row['resources'])];
                    $fields['learning_activity_objects'] = array_map(
                        fn($key) => ['learning_object_id' => $find($ids, $key, 'learning object')],
                        $row['learning_objects'],
                    );
                    array_push($associated, 'Strategies', 'Resources', 'LearningActivityObjects');
                } elseif ($type === 'exams') {
                    $fields['competencies'] = ['_ids' => array_map(fn($key) => $find($competencies, $key, 'competency'), $row['competencies'])];
                    $associated[] = 'Competencies';
                }
                $entity = $table->newEntity($fields + ['_translations' => $translations], ['associated' => $associated]);
                $table->saveOrFail($entity, ['revisionComment' => __('Reference dataset')]);
                if (isset($row['key'])) {
                    $ids[$row['key']] = (int)$entity->get('id');
                }
                $counts[$type]++;
            }
        }

        return $ids;
    }

    /**
     * Ids of documents loaded before, found by their English title; null when one is missing.
     *
     * @param array<string, mixed> $data Dataset
     * @param array<string, \Cake\ORM\Table> $tables Tables by dataset key
     * @return array<string, int>|null
     */
    private function existingIds(array $data, array $tables): ?array
    {
        $ids = [];
        foreach ($tables as $type => $table) {
            foreach ($data[$type] as $row) {
                if (!isset($row['key'])) {
                    continue;
                }
                $found = $table->find()->select(['id'])->where([$table->aliasField('title') => $row['title']['en'] ?? ''])->first();
                if ($found === null) {
                    return null;
                }
                $ids[$row['key']] = (int)$found->get('id');
            }
        }

        return $ids;
    }

    /**
     * A dataset row's translated fields: the reference language's text, and the others.
     *
     * @param \App\Model\Table\DocumentsTable $table Table
     * @param array<string, mixed> $row Row
     * @param string $reference Reference locale
     * @return array{0: array<string, string>, 1: array<string, array<string, string>>}
     */
    private function texts(DocumentsTable $table, array $row, string $reference): array
    {
        $fields = [];
        $translations = [];
        foreach ($table->translatedFields() as $field) {
            foreach ($row[$field] ?? [] as $language => $text) {
                $locale = Locales::match($language);
                if ($locale === $reference) {
                    $fields[$field] = $text;
                } elseif ($locale !== null) {
                    $translations[$locale][$field] = $text;
                }
            }
        }

        return [$fields, $translations];
    }
}
