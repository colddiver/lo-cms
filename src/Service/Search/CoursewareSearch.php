<?php
declare(strict_types=1);

namespace App\Service\Search;

use App\Model\Table\CompetenciesTable;
use App\Model\Table\DocumentsTable;
use App\Policy\AccessPolicy;
use Cake\ORM\Behavior\TranslateBehavior;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * Search across courseware (references, learning objects, learning activities, exams, courses,
 * curricula, external training, staffing processes) with facets: document type, unit, learning strategy, and each level of the competency hierarchy.
 *
 * Words are looked for in every translated field, in every language. The documents found are
 * faceted in memory, so a facet's counts take the other chosen facets into account; there is no
 * index table. Only what the reader may open is searched.
 *
 * What a document is linked to, for the facets:
 * - a learning object: its sub-competency; the strategies of the activities that cover it;
 * - a learning activity: its strategies; the sub-competencies of its learning objects;
 * - an exam: the sub-competencies it assesses;
 * - a reference: its competency, if any;
 * - a course: the strategies and sub-competencies of what its outline holds;
 * - external training and a staffing process: the competencies they give;
 * - a curriculum: the competencies of its competency table.
 */
class CoursewareSearch
{
    use LocatorAwareTrait;

    /**
     * Document types: table alias => controller.
     */
    public const TYPES = [
        'Curricula' => 'Curricula',
        'Courses' => 'Courses',
        'LearningObjects' => 'LearningObjects',
        'LearningActivities' => 'LearningActivities',
        'ReferenceDocuments' => 'References',
        'Exams' => 'Exams',
        'ExternalTrainings' => 'ExternalTrainings',
        'StaffingProcesses' => 'StaffingProcesses',
    ];

    /**
     * Names of the document types, in the current locale: table alias => [one, the list].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function typeNames(): array
    {
        return [
            'Curricula' => [__('Curriculum'), __('Curricula')],
            'Courses' => [__('Course'), __('Courses')],
            'LearningObjects' => [__('Learning object'), __('Learning objects')],
            'LearningActivities' => [__('Learning activity'), __('Learning activities')],
            'ReferenceDocuments' => [__('Reference'), __('References')],
            'Exams' => [__('Exam'), __('Exams')],
            'ExternalTrainings' => [__('External training'), __('External training')],
            'StaffingProcesses' => [__('Staffing process'), __('Staffing processes')],
        ];
    }

    /**
     * Facets, in the order shown. The competency levels are facets of their own.
     */
    public const FACETS = [
        'type', 'unit', 'strategy',
        CompetenciesTable::AREA, CompetenciesTable::GENERAL, CompetenciesTable::SPECIFIC, CompetenciesTable::SUB,
    ];

    /**
     * @param \App\Policy\AccessPolicy $policy Access rules
     * @param array<string, mixed>|null $user The reader
     */
    public function __construct(private readonly AccessPolicy $policy, private readonly ?array $user)
    {
    }

    /**
     * @param string $words Words, all of which must appear
     * @param array<string, list<string>> $chosen Chosen values per facet (any of them matches)
     * @return array{results: list<array<string, mixed>>, facets: array<string, array<string, int>>}
     */
    public function search(string $words, array $chosen): array
    {
        $documents = $this->documents($words);
        $chosen = array_filter(array_intersect_key($chosen, array_flip(self::FACETS)));
        $matches = fn(array $doc, ?string $except) => array_reduce(
            array_keys($chosen),
            fn(bool $ok, string $facet) => $ok && ($facet === $except || array_intersect($chosen[$facet], $doc['facets'][$facet] ?? []) !== []),
            true,
        );
        $facets = array_fill_keys(self::FACETS, []);
        foreach ($documents as $doc) {
            foreach (self::FACETS as $facet) {
                if (!$matches($doc, $facet)) {
                    continue;
                }
                foreach (array_unique($doc['facets'][$facet] ?? []) as $value) {
                    $facets[$facet][$value] = ($facets[$facet][$value] ?? 0) + 1;
                }
            }
        }
        $results = array_values(array_filter($documents, fn($doc) => $matches($doc, null)));
        usort($results, fn($a, $b) => [array_search($a['type'], array_keys(self::TYPES), true), mb_strtolower($a['title'])]
            <=> [array_search($b['type'], array_keys(self::TYPES), true), mb_strtolower($b['title'])]);

        return ['results' => $results, 'facets' => $facets];
    }

    /**
     * Every document the reader may open that contains the words, with its facet values.
     *
     * @param string $words Words
     * @return list<array<string, mixed>>
     */
    private function documents(string $words): array
    {
        $readable = $this->policy->readableUnits($this->user);
        $mayRead = $this->user !== null || $this->policy->guestsAllowed();
        $out = [];
        $ids = [];
        foreach (array_keys(self::TYPES) as $type) {
            if (!$mayRead) {
                break;
            }
            /** @var \App\Model\Table\DocumentsTable $table */
            $table = $this->fetchTable($type);
            $open = in_array($type, AccessPolicy::OPEN_DOCUMENTS, true);
            if (!$open && $readable === []) {
                continue;
            }
            $query = $table->find('listing', units: $open ? null : $readable);
            $this->matchWords($table, $query, $words);
            foreach ($query->all() as $document) {
                $ids[$type][] = (int)$document->id;
                $out[$type . ':' . $document->id] = [
                    'type' => $type,
                    'controller' => self::TYPES[$type],
                    'id' => (int)$document->id,
                    'document' => $document,
                    'title' => (string)$document->get('title'),
                    'facets' => [
                        'type' => [$type],
                        'unit' => array_map('strval', $document->unitIds()),
                    ],
                ];
            }
        }
        foreach ($this->links($ids) as $key => $links) {
            if (isset($out[$key])) {
                $out[$key]['facets']['strategy'] = array_map('strval', array_values(array_unique($links['strategy'])));
                foreach ($this->levels(array_values(array_unique($links['competency']))) as $level => $nodes) {
                    $out[$key]['facets'][$level] = $nodes;
                }
            }
        }

        return array_values($out);
    }

    /**
     * Keep the documents whose translated fields, in any language, contain every word.
     *
     * @param \App\Model\Table\DocumentsTable $table Table
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @param string $words Words
     * @return void
     */
    private function matchWords(DocumentsTable $table, SelectQuery $query, string $words): void
    {
        $translate = $table->getBehavior('Translate');
        assert($translate instanceof TranslateBehavior);
        $shadow = $translate->getStrategy()->getTranslationTable();
        $fields = $table->translatedFields();
        if ($table->hasField('code')) {
            $fields[] = 'code';
        }
        foreach (preg_split('/\s+/u', trim($words), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word) . '%';
            $main = [];
            foreach ($fields as $field) {
                $main[] = [$table->aliasField($field) . ' LIKE' => $like];
            }
            $translated = [];
            foreach ($table->translatedFields() as $field) {
                $translated[] = [$field . ' LIKE' => $like];
            }
            $inTranslation = $shadow->find()->select(['id'])->where(['OR' => $translated]);
            $query->where(['OR' => array_merge($main, [[$table->aliasField('id') . ' IN' => $inTranslation]])]);
        }
    }

    /**
     * Strategies and sub-competencies (or other nodes, for references) linked to each document.
     *
     * @param array<string, list<int>> $ids Document ids by type
     * @return array<string, array{strategy: list<int>, competency: list<int>}> By "Type:id"
     */
    private function links(array $ids): array
    {
        $db = $this->fetchTable('Courses')->getConnection();
        $rows = fn(string $table, array $fields, array $where) => $db->selectQuery($fields, $table)->where($where)->execute()->fetchAll('assoc');
        $out = [];
        $add = function (string $key, string $what, int $value) use (&$out): void {
            $out[$key] ??= ['strategy' => [], 'competency' => []];
            $out[$key][$what][] = $value;
        };
        // What each activity and learning object brings, wherever it is used.
        $activityStrategies = [];
        foreach ($rows('learning_activity_strategies', ['learning_activity_id', 'lookup_id'], []) as $row) {
            $activityStrategies[(int)$row['learning_activity_id']][] = (int)$row['lookup_id'];
        }
        $objectCompetency = [];
        foreach ($rows('learning_objects', ['id', 'competency_id'], []) as $row) {
            $objectCompetency[(int)$row['id']] = (int)$row['competency_id'];
        }
        $activityObjects = [];
        foreach ($rows('learning_activity_objects', ['learning_activity_id', 'learning_object_id'], []) as $row) {
            $activityObjects[(int)$row['learning_activity_id']][] = (int)$row['learning_object_id'];
        }

        foreach ($ids['LearningObjects'] ?? [] as $id) {
            $add('LearningObjects:' . $id, 'competency', $objectCompetency[$id] ?? 0);
        }
        foreach ($activityObjects as $activity => $objects) {
            foreach ($objects as $object) {
                foreach ($activityStrategies[$activity] ?? [] as $strategy) {
                    $add('LearningObjects:' . $object, 'strategy', $strategy);
                }
                $add('LearningActivities:' . $activity, 'competency', $objectCompetency[$object] ?? 0);
            }
        }
        foreach ($activityStrategies as $activity => $strategies) {
            foreach ($strategies as $strategy) {
                $add('LearningActivities:' . $activity, 'strategy', $strategy);
            }
        }
        foreach ($rows('exam_competencies', ['exam_id', 'competency_id'], []) as $row) {
            $add('Exams:' . $row['exam_id'], 'competency', (int)$row['competency_id']);
        }
        foreach ($rows('reference_documents', ['id', 'competency_id'], ['competency_id IS NOT' => null]) as $row) {
            $add('ReferenceDocuments:' . $row['id'], 'competency', (int)$row['competency_id']);
        }
        $given = [
            'external_training_competencies' => ['ExternalTrainings', 'external_training_id'],
            'staffing_process_competencies' => ['StaffingProcesses', 'staffing_process_id'],
        ];
        foreach ($given as $join => [$type, $key]) {
            foreach ($rows($join, [$key, 'competency_id'], []) as $row) {
                $add($type . ':' . $row[$key], 'competency', (int)$row['competency_id']);
            }
        }
        $tableCompetencies = [];
        foreach ($rows('competency_table_items', ['competency_table_id', 'competency_id'], []) as $row) {
            $tableCompetencies[(int)$row['competency_table_id']][] = (int)$row['competency_id'];
        }
        foreach ($rows('curricula', ['id', 'competency_table_id'], []) as $row) {
            foreach ($tableCompetencies[(int)$row['competency_table_id']] ?? [] as $competency) {
                $add('Curricula:' . $row['id'], 'competency', $competency);
            }
        }
        foreach ($rows('course_outline_items', ['course_id', 'learning_activity_id', 'learning_object_id'], []) as $row) {
            $key = 'Courses:' . $row['course_id'];
            if ($row['learning_activity_id'] !== null) {
                foreach ($activityStrategies[(int)$row['learning_activity_id']] ?? [] as $strategy) {
                    $add($key, 'strategy', $strategy);
                }
            }
            if ($row['learning_object_id'] !== null) {
                $add($key, 'competency', $objectCompetency[(int)$row['learning_object_id']] ?? 0);
            }
        }

        return $out;
    }

    /**
     * @var array<int, array{level: string, parent_id: int|null}>|null
     */
    private ?array $tree = null;

    /**
     * The nodes, at each level, that these competencies are or sit under.
     *
     * @param list<int> $competencies Node ids
     * @return array<string, list<string>> Level => node ids
     */
    private function levels(array $competencies): array
    {
        if ($this->tree === null) {
            $this->tree = [];
            foreach ($this->fetchTable('Competencies')->find()->select(['id', 'level', 'parent_id'])->disableHydration()->all() as $row) {
                $this->tree[(int)$row['id']] = ['level' => (string)$row['level'], 'parent_id' => $row['parent_id'] === null ? null : (int)$row['parent_id']];
            }
        }
        $out = [];
        foreach ($competencies as $id) {
            for ($node = $id; $node !== null && isset($this->tree[$node]); $node = $this->tree[$node]['parent_id']) {
                $level = $this->tree[$node]['level'];
                if (!in_array((string)$node, $out[$level] ?? [], true)) {
                    $out[$level][] = (string)$node;
                }
            }
        }

        return $out;
    }
}
