<?php
declare(strict_types=1);

namespace App\Service\Assistant;

use App\Ai\AiClient;
use App\Model\Entity\Competency;
use App\Model\Entity\Course;
use App\Model\Entity\Curriculum;
use App\Model\Entity\Document;
use App\Model\Table\CompetenciesTable;
use App\Policy\AccessPolicy;
use App\Service\Competencies\CompetencyPicker;
use App\Service\Courses\CourseOutline;
use App\Service\Curricula\Coverage;
use App\Service\Curricula\CurriculumOutline;
use App\Service\Help\HelpSearch;
use App\Service\Help\HelpTopics;
use App\Service\Search\CoursewareSearch;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Throwable;

/**
 * The assistant's tools. They read; none writes. Each runs as the person asking: a document they
 * may not open is "not found", instructor content is left out for others, and a record type
 * administrators do not allow to be sent to the assistant is refused by name. Results are JSON,
 * each record with the URL of its page, so answers can link to it.
 */
class AssistantTools
{
    use LocatorAwareTrait;

    public const CATEGORY = 'assistant';

    /**
     * Fields only instructors of the document's units read, by type.
     *
     * @var array<string, list<string>>
     */
    public const INSTRUCTOR_FIELDS = [
        'LearningObjects' => ['instructor_information', 'workbook_information'],
        'Courses' => ['training_standards', 'schedule'],
    ];

    /**
     * Results listed at most.
     */
    public const MAX_RESULTS = 25;

    /**
     * @param \App\Ai\AiClient $client Gateway (what may be sent)
     * @param \App\Policy\AccessPolicy $policy Access rules
     * @param array<string, mixed>|null $user The person asking
     * @param string $language Help language (en or fr)
     */
    public function __construct(
        private readonly AiClient $client,
        private readonly AccessPolicy $policy,
        private readonly ?array $user,
        private readonly string $language = 'en',
    ) {
    }

    /**
     * @var array{conversation: int|null, run: int|null, locale: string}
     */
    private array $context = ['conversation' => null, 'run' => null, 'locale' => 'en_CA'];

    /**
     * What a proposal made now belongs to: the conversation, the model call that asked for it,
     * and the language the person writes in.
     *
     * @param int|null $conversationId Conversation
     * @param int|null $runId AI run
     * @param string $locale Locale
     * @return void
     */
    public function setContext(?int $conversationId, ?int $runId, string $locale): void
    {
        $this->context = ['conversation' => $conversationId, 'run' => $runId, 'locale' => $locale];
    }

    /**
     * Whether the drafting tools are offered: to people who may write courseware.
     *
     * @return bool
     */
    public function mayPropose(): bool
    {
        return $this->proposals()->mayPropose();
    }

    /**
     * @return \App\Service\Assistant\Proposals
     */
    private function proposals(): Proposals
    {
        return new Proposals($this->policy, $this->user);
    }

    /**
     * The tools, as the model sees them.
     *
     * @return list<array{name: string, description: string, schema: array<string, mixed>}>
     */
    public function definitions(): array
    {
        $types = array_keys(CoursewareSearch::TYPES);

        $tools = [
            [
                'name' => 'search_courseware',
                'description' => 'Find documents (curricula, courses, learning objects, learning activities, references, exams, '
                    . 'external training, staffing processes) whose title or text holds every word, in any language, or that are about '
                    . 'a competency. Returns type, id, title and URL. Use it to find ids before reading.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'words' => ['type' => 'string', 'description' => 'Words that must all appear; empty to list by competency or type only.'],
                        'type' => ['type' => 'string', 'enum' => $types, 'description' => 'Only this document type.'],
                        'competency_id' => ['type' => 'integer', 'description' => 'Only documents about this competency (or under it).'],
                    ],
                ],
            ],
            [
                'name' => 'read_document',
                'description' => 'Read one document: its texts and what it holds (a course\'s outline with the competencies and environments '
                    . 'its activities reach, a learning object\'s competency, the competencies external training or a staffing process gives, '
                    . 'a curriculum\'s outline and competency table).',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => $types],
                        'id' => ['type' => 'integer'],
                    ],
                    'required' => ['type', 'id'],
                ],
            ],
            [
                'name' => 'find_competencies',
                'description' => 'Search the competency hierarchy (areas, general, specific and sub-competencies) by words, or read one '
                    . 'competency by id: its path, children, and the competency tables and learning objects that use it.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'words' => ['type' => 'string'],
                        'id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'similar_competencies',
                'description' => 'Existing sub-competencies whose body is close to a statement, to reuse one instead of writing it again.',
                'schema' => [
                    'type' => 'object',
                    'properties' => ['body' => ['type' => 'string', 'description' => 'What the person does, after the verb.']],
                    'required' => ['body'],
                ],
            ],
            [
                'name' => 'read_competency_table',
                'description' => 'List the competency tables (no id), or read one: each row\'s competency, with its path, and the '
                    . 'performance environment the job requires.',
                'schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
            ],
            [
                'name' => 'curriculum_coverage',
                'description' => 'How a curriculum covers its competency table, row by row: covered, partly covered, not covered or not '
                    . 'applicable, with what gives each competency and at which environment. Worked out by lo-cms, not estimated.',
                'schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']],
            ],
            [
                'name' => 'read_help',
                'description' => 'The lo-cms manual: search it by words, or read one topic by its slug. Use it for any question about how '
                    . 'to use lo-cms, so answers follow what the manual says.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'words' => ['type' => 'string'],
                        'topic' => ['type' => 'string', 'description' => 'A topic slug from a search result.'],
                    ],
                ],
            ],
        ];
        if (!$this->mayPropose()) {
            return $tools;
        }
        $text = ['type' => 'string', 'description' => 'Markdown.'];
        $tools[] = [
            'name' => 'propose_learning_objects',
            'description' => 'Propose new learning objects, one per sub-competency, for the person to review. Nothing is saved: '
                . 'the person accepts, edits or discards each one. Write in the language the person writes in. Reference '
                . 'information is what learners read to acquire the competency; instructor information is how to teach it and check it '
                . 'was acquired; workbook information is exercises for learners. At most ' . Proposals::MAX_ITEMS . ' per proposal.',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'What the proposal is, in a few words, for the person\'s list.'],
                    'items' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'competency_id' => ['type' => 'integer', 'description' => 'An active sub-competency.'],
                            'title' => ['type' => 'string'],
                            'reference_information' => $text,
                            'instructor_information' => $text,
                            'workbook_information' => $text,
                            'note' => ['type' => 'string', 'description' => 'Why, in a sentence, for the reviewer.'],
                        ],
                        'required' => ['competency_id', 'title', 'reference_information'],
                    ]],
                ],
                'required' => ['title', 'items'],
            ],
        ];
        $tools[] = [
            'name' => 'propose_changes',
            'description' => 'Propose changes to the texts (title and text fields, as read_document gives them) of documents the '
                . 'person may edit, for them to review. Nothing is saved until they accept. Give each changed field in full, written in '
                . 'the document\'s reference language (reference_locale in read_document); leave out fields that do not change. Read '
                . 'the document first. At most ' . Proposals::MAX_ITEMS . ' per proposal.',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'What the proposal is, in a few words, for the person\'s list.'],
                    'items' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => array_keys(CoursewareSearch::TYPES)],
                            'id' => ['type' => 'integer'],
                            'fields' => ['type' => 'object', 'description' => 'Field name => new text.', 'additionalProperties' => ['type' => 'string']],
                            'note' => ['type' => 'string', 'description' => 'Why, in a sentence, for the reviewer.'],
                        ],
                        'required' => ['type', 'id', 'fields'],
                    ]],
                ],
                'required' => ['title', 'items'],
            ],
        ];

        return $tools;
    }

    /**
     * Run a tool.
     *
     * @param string $name Tool
     * @param array<string, mixed> $input Input
     * @return array{content: string, error: bool}
     */
    public function run(string $name, array $input): array
    {
        try {
            $result = match ($name) {
                'search_courseware' => $this->searchCourseware($input),
                'read_document' => $this->readDocument((string)($input['type'] ?? ''), (int)($input['id'] ?? 0)),
                'find_competencies' => $this->findCompetencies($input),
                'similar_competencies' => $this->similarCompetencies((string)($input['body'] ?? '')),
                'read_competency_table' => $this->readCompetencyTable(isset($input['id']) ? (int)$input['id'] : null),
                'curriculum_coverage' => $this->curriculumCoverage((int)($input['id'] ?? 0)),
                'read_help' => $this->readHelp($input),
                'propose_learning_objects' => $this->mayPropose()
                    ? $this->proposals()->proposeLearningObjects(
                        (string)($input['title'] ?? ''),
                        array_values((array)($input['items'] ?? [])),
                        $this->context['locale'],
                        $this->context['conversation'],
                        $this->context['run'],
                    )
                    : throw new ToolError('This person may not write courseware.'),
                'propose_changes' => $this->mayPropose()
                    ? $this->proposals()->proposeChanges(
                        (string)($input['title'] ?? ''),
                        array_values((array)($input['items'] ?? [])),
                        $this->context['conversation'],
                        $this->context['run'],
                        fn(string $type) => $this->client->maySend(self::CATEGORY, $type),
                    )
                    : throw new ToolError('This person may not write courseware.'),
                default => throw new ToolError("There is no tool named {$name}."),
            };

            return ['content' => (string)json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'error' => false];
        } catch (ToolError $e) {
            return ['content' => $e->getMessage(), 'error' => true];
        } catch (RecordNotFoundException) {
            return ['content' => 'Not found, or you may not read it.', 'error' => true];
        } catch (Throwable $e) {
            return ['content' => 'The tool failed: ' . $e->getMessage(), 'error' => true];
        }
    }

    /**
     * @param array<string, mixed> $input Input
     * @return array<string, mixed>
     */
    private function searchCourseware(array $input): array
    {
        $chosen = [];
        if (!empty($input['type'])) {
            $chosen['type'] = [(string)$input['type']];
        }
        if (!empty($input['competency_id'])) {
            $node = $this->competencies()->get((int)$input['competency_id']);
            $chosen[(string)$node->get('level')] = [(string)$node->get('id')];
        }
        $found = (new CoursewareSearch($this->policy, $this->user))->search(trim((string)($input['words'] ?? '')), $chosen);
        $out = [];
        foreach ($found['results'] as $result) {
            if (!$this->client->maySend(self::CATEGORY, $result['type'])) {
                continue;
            }
            $document = $result['document'];
            $out[] = array_filter([
                'type' => $result['type'],
                'id' => $result['id'],
                'title' => $result['title'],
                'code' => $document->get('code'),
                'retired' => $document->get('active') ? null : true,
                'url' => $this->url($result['controller'], $result['id']),
            ], fn($value) => $value !== null);
        }

        return ['count' => count($out), 'results' => array_slice($out, 0, self::MAX_RESULTS)];
    }

    /**
     * @param string $type Table alias
     * @param int $id Id
     * @return array<string, mixed>
     */
    private function readDocument(string $type, int $id): array
    {
        if (!isset(CoursewareSearch::TYPES[$type])) {
            throw new ToolError('Unknown document type ' . $type . '.');
        }
        $this->allowed($type);
        $contain = match ($type) {
            'LearningObjects' => ['Units', 'Competencies' => ['Verbs']],
            'LearningActivities' => ['Units', 'PerformanceEnvironments', 'LearningActivityObjects' => ['LearningObjects']],
            'Exams' => ['Units', 'Competencies' => ['Verbs']],
            'Courses' => ['Units', 'Prerequisites', 'CourseExams' => ['Exams'], 'CourseOutlineItems' => [
                'LearningActivities' => ['PerformanceEnvironments'],
                'LearningObjects' => ['Competencies' => ['Verbs']],
            ]],
            'Curricula' => ['Units', 'CompetencyTables', 'CurriculumItems' => ['StaffingProcesses', 'ExternalTrainings', 'Courses']],
            'ExternalTrainings', 'StaffingProcesses' => ['Units', 'CoveredCompetencies' => ['Competencies' => ['Verbs'], 'PerformanceEnvironments']],
            default => ['Units'],
        };
        /** @var \App\Model\Table\DocumentsTable $table */
        $table = $this->fetchTable($type);
        // The reference language's texts: what a change is proposed against.
        $document = $table->find('forEditing')->contain($contain)->where([$table->aliasField('id') => $id])->firstOrFail();
        assert($document instanceof Document);
        if (!$this->policy->canReadDocument($this->user, $type, $document->unitIds())) {
            throw new RecordNotFoundException();
        }
        $instructor = $this->policy->canReadInstructorContent($this->user, $document->unitIds());
        $out = [
            'type' => $type,
            'id' => $id,
            'title' => (string)$document->get('title'),
            'url' => $this->url(CoursewareSearch::TYPES[$type], $id),
            'units' => array_map(fn($unit) => (string)$unit->get('name'), (array)$document->get('units')),
            'retired' => !$document->get('active'),
            'reference_locale' => $document->get('reference_locale'),
            'may_edit' => $this->policy->canEditCourseware($this->user, $document->unitIds()),
        ];
        foreach (['code', 'provider', 'duration_minutes', 'delivery_minutes'] as $field) {
            if ($document->get($field) !== null && $document->get($field) !== '') {
                $out[$field] = $document->get($field);
            }
        }
        $texts = [];
        foreach ($table->translatedFields() as $field) {
            if ($field === 'title' || (!$instructor && in_array($field, self::INSTRUCTOR_FIELDS[$type] ?? [], true))) {
                continue;
            }
            $value = trim((string)$document->get($field));
            if ($value !== '') {
                $texts[$field] = $value;
            }
        }
        $out['texts'] = $texts;
        if (!$instructor && isset(self::INSTRUCTOR_FIELDS[$type])) {
            $out['left_out'] = 'Instructor content is only for instructors of this document\'s units.';
        }

        return $out + $this->details($type, $document);
    }

    /**
     * What a document holds, by type.
     *
     * @param string $type Table alias
     * @param \App\Model\Entity\Document $document Document
     * @return array<string, mixed>
     */
    private function details(string $type, Document $document): array
    {
        $paths = $this->paths();
        $describe = fn(?Competency $node) => $node === null ? null
            : ['id' => (int)$node->id, 'competency' => $node->text, 'path' => $paths[$node->id] ?? ''];
        switch ($type) {
            case 'LearningObjects':
                return ['competency' => $describe($document->get('competency'))];
            case 'Exams':
                return ['assesses' => array_map($describe, (array)$document->get('competencies'))];
            case 'LearningActivities':
                return [
                    'environment' => $document->get('performance_environment')?->get('code'),
                    'learning_objects' => array_map(
                        fn($link) => ['id' => (int)$link->get('learning_object_id'), 'title' => (string)$link->get('learning_object')?->get('title')],
                        (array)$document->get('learning_activity_objects'),
                    ),
                ];
            case 'ExternalTrainings':
            case 'StaffingProcesses':
                return ['gives' => array_map(
                    fn($row) => ($describe($row->get('competency')) ?? []) + ['environment' => $row->get('performance_environment')?->get('code')],
                    (array)$document->get('covered_competencies'),
                )];
            case 'Courses':
                assert($document instanceof Course);
                $outline = new CourseOutline($document);
                $groups = [];
                foreach ($outline->groups() as $group) {
                    $entries = [];
                    foreach ($group['entries'] as $entry) {
                        $item = $entry['item'];
                        $record = $item->get('learning_activity') ?? $item->get('learning_object');
                        $entries[] = array_filter([
                            'kind' => $item->type,
                            'title' => (string)$record?->get('title'),
                            'environment' => $item->get('learning_activity')?->get('performance_environment')?->get('code'),
                            'minutes' => $item->get('learning_activity')?->get('delivery_minutes'),
                            'learning_objects' => array_map(fn($o) => (string)$o->get('learning_object')?->get('title'), $entry['objects']) ?: null,
                        ], fn($value) => $value !== null && $value !== '');
                    }
                    $groups[] = ['group' => $group['group']?->get('title'), 'entries' => $entries];
                }

                return [
                    'outline' => $groups,
                    'competencies_taught' => array_map(fn(array $taught) => ($describe($taught['competency']) ?? []) + [
                        'environments' => $taught['environments'] ?: ['none (taught directly in a group)'],
                    ], $outline->competencies()),
                    'delivery_minutes' => $outline->deliveryTime()['minutes'],
                    'prerequisites' => array_map(fn($c) => $c->get('code') . ' ' . $c->get('title'), (array)$document->get('prerequisites')),
                    'exams' => array_map(fn($e) => (string)$e->get('exam')?->get('title'), (array)$document->get('course_exams')),
                ];
            case 'Curricula':
                assert($document instanceof Curriculum);
                $this->allowed('CompetencyTables');
                $groups = [];
                foreach ((new CurriculumOutline($document))->groups() as $group) {
                    $groups[] = [
                        'group' => $group['group']?->get('title'),
                        'entries' => array_map(fn($item) => [
                            'kind' => $item->type,
                            'title' => (string)$item->record()?->get('title'),
                            'id' => $item->recordId(),
                        ], $group['entries']),
                    ];
                }

                return [
                    'competency_table' => [
                        'id' => (int)$document->get('competency_table_id'),
                        'title' => (string)$document->get('competency_table')?->get('title'),
                    ],
                    'outline' => $groups,
                    'coverage' => 'Use curriculum_coverage for how the outline covers the table.',
                ];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $input Input
     * @return array<string, mixed>
     */
    private function findCompetencies(array $input): array
    {
        $this->allowed('Competencies');
        $table = $this->competencies();
        $paths = $this->paths();
        if (!empty($input['id'])) {
            $node = $table->get((int)$input['id'], contain: ['Verbs' => ['VerbDomains'], 'ChildCompetencies' => ['Verbs']]);
            assert($node instanceof Competency);
            $rows = $this->fetchTable('CompetencyTableItems')->find()
                ->contain(['CompetencyTables', 'PerformanceEnvironments'])
                ->where(['CompetencyTableItems.competency_id' => $node->id])
                ->all();
            $objects = $this->fetchTable('LearningObjects')->find()
                ->where(['LearningObjects.competency_id' => $node->id, 'LearningObjects.active' => true])
                ->all();

            return [
                'id' => (int)$node->id,
                'level' => $node->level,
                'competency' => $node->text,
                'verb_domain' => $node->verb?->get('verb_domain')?->get('key'),
                'path' => $paths[$node->id] ?? '',
                'retired' => !$node->active,
                'url' => $this->url('Competencies', (int)$node->id),
                'children' => array_map(fn($child) => ['id' => (int)$child->id, 'competency' => $child->text], (array)$node->get('child_competencies')),
                'in_tables' => $this->client->maySend(self::CATEGORY, 'CompetencyTables') ? array_map(fn($row) => [
                    'table_id' => (int)$row->get('competency_table_id'),
                    'table' => (string)$row->get('competency_table')?->get('title'),
                    'environment' => $row->get('performance_environment')?->get('code'),
                ], $rows->toList()) : 'not sent',
                'learning_objects' => $this->client->maySend(self::CATEGORY, 'LearningObjects')
                    ? array_map(fn($o) => ['id' => (int)$o->get('id'), 'title' => (string)$o->get('title')], $objects->toList()) : 'not sent',
            ];
        }
        $words = CompetenciesTable::significantWords((string)($input['words'] ?? ''));
        if (!$words) {
            throw new ToolError('Give words to search for, or an id.');
        }
        $out = [];
        foreach ($table->find('ordered')->all() as $node) {
            assert($node instanceof Competency);
            $text = HelpSearch::fold($node->text . ' ' . ($paths[$node->id] ?? ''));
            foreach ($words as $word) {
                if (!str_contains($text, HelpSearch::fold($word))) {
                    continue 2;
                }
            }
            $out[] = ['id' => (int)$node->id, 'level' => $node->level, 'competency' => $node->text, 'path' => $paths[$node->id] ?? ''];
        }

        return ['count' => count($out), 'results' => array_slice($out, 0, self::MAX_RESULTS)];
    }

    /**
     * @param string $body Body
     * @return array<string, mixed>
     */
    private function similarCompetencies(string $body): array
    {
        $this->allowed('Competencies');
        $paths = $this->paths();

        return ['results' => array_map(fn(array $hit) => [
            'id' => (int)$hit['competency']->id,
            'competency' => $hit['competency']->text,
            'path' => $paths[$hit['competency']->id] ?? '',
            'score' => $hit['score'],
        ], $this->competencies()->similar($body))];
    }

    /**
     * @param int|null $id Table id
     * @return array<string, mixed>
     */
    private function readCompetencyTable(?int $id): array
    {
        $this->allowed('CompetencyTables');
        $tables = $this->fetchTable('CompetencyTables');
        if ($id === null) {
            return ['tables' => array_map(fn($t) => [
                'id' => (int)$t->get('id'),
                'title' => (string)$t->get('title'),
                'job' => $t->get('job'),
                'url' => $this->url('CompetencyTables', (int)$t->get('id')),
            ], $tables->find()->where(['CompetencyTables.active' => true])->orderByAsc('CompetencyTables.title')->all()->toList())];
        }
        $table = $tables->get($id, contain: ['CompetencyTableItems' => ['Competencies' => ['Verbs' => ['VerbDomains']], 'PerformanceEnvironments']]);
        $paths = $this->paths();

        return [
            'id' => $id,
            'title' => (string)$table->get('title'),
            'job' => $table->get('job'),
            'owner' => $table->get('owner'),
            'description' => $table->get('description'),
            'url' => $this->url('CompetencyTables', $id),
            'rows' => array_values(array_map(fn($row, $i) => [
                'row' => $i + 1,
                'competency_id' => (int)$row->get('competency_id'),
                'competency' => (string)$row->get('competency')?->text,
                'level' => $row->get('competency')?->level,
                'verb_domain' => $row->get('competency')?->verb?->get('verb_domain')?->get('key'),
                'path' => $paths[(int)$row->get('competency_id')] ?? '',
                'environment' => $row->get('performance_environment')?->get('code'),
            ], (array)$table->get('competency_table_items'), array_keys((array)$table->get('competency_table_items')))),
            'environments' => $this->fetchTable('PerformanceEnvironments')->find()->orderByAsc('sort_order')->all()
                ->combine('code', fn($e) => $e->get('name'))->toArray(),
        ];
    }

    /**
     * @param int $id Curriculum id
     * @return array<string, mixed>
     */
    private function curriculumCoverage(int $id): array
    {
        $this->allowed('Curricula');
        $this->allowed('CompetencyTables');
        $curriculum = $this->fetchTable('Curricula')->get($id, contain: ['Units', 'CurriculumItems' => ['StaffingProcesses', 'ExternalTrainings', 'Courses']]);
        assert($curriculum instanceof Curriculum);
        if (!$this->policy->canReadDocument($this->user, 'Curricula', $curriculum->unitIds())) {
            throw new RecordNotFoundException();
        }
        $coverage = new Coverage($curriculum);
        $names = Coverage::statusNames();
        $rows = [];
        foreach ($coverage->rows() as $i => $row) {
            $rows[] = array_filter([
                'row' => $i + 1,
                'competency' => $row['competency']->text,
                'required' => $row['required'],
                'status' => $row['status'],
                'sub_competencies' => $row['asked'] > 1 ? "{$row['met']} of {$row['asked']} at the required environment" : null,
                'given_by' => array_map(fn($source) => [
                    'kind' => $source['item']->type,
                    'title' => (string)$source['item']->record()?->get('title'),
                    'environments' => array_map(fn($code) => $code === '' ? 'none' : $code, $source['codes']),
                ], $row['sources']),
                'short_of' => array_map(fn($node) => $node->text, $row['short']) ?: null,
            ], fn($value) => $value !== null);
        }

        return [
            'curriculum' => (string)$curriculum->get('title'),
            'url' => $this->url('Curricula', $id) . '#coverage',
            'summary' => array_combine(array_keys($names), array_map(fn($status) => $coverage->summary()[$status], array_keys($names))),
            'rows' => $rows,
        ];
    }

    /**
     * @param array<string, mixed> $input Input
     * @return array<string, mixed>
     */
    private function readHelp(array $input): array
    {
        $topics = new HelpTopics();
        $slug = trim((string)($input['topic'] ?? ''));
        if ($slug !== '') {
            $topic = $topics->find($slug);
            if ($topic === null || !$topics->mayRead($this->user, (string)$topic['audience'])) {
                throw new ToolError('No such topic, or not for you.');
            }
            $language = $topics->languageFor($slug, $this->language) ?? 'en';

            return [
                'topic' => $slug,
                'title' => $topics->title($slug, $language),
                'url' => Router::url(['prefix' => false, 'plugin' => false, 'controller' => 'Help', 'action' => 'view', $slug]),
                'text' => (string)$topics->markdown($slug, $language),
            ];
        }
        $results = (new HelpSearch($topics))->search($this->user, $this->language, (string)($input['words'] ?? ''));

        return ['results' => array_map(fn(array $hit) => [
            'topic' => $hit['slug'],
            'title' => $hit['title'],
            'url' => Router::url(['prefix' => false, 'plugin' => false, 'controller' => 'Help', 'action' => 'view', $hit['slug']]),
            'sections' => $hit['sections'],
        ], array_slice($results, 0, 8))];
    }

    /**
     * @param string $source Table alias
     * @return void
     */
    private function allowed(string $source): void
    {
        if (!$this->client->maySend(self::CATEGORY, $source)) {
            throw new ToolError("Administrators do not allow {$source} to be sent to the assistant.");
        }
    }

    /**
     * @param string $controller Controller
     * @param int $id Id
     * @return string
     */
    private function url(string $controller, int $id): string
    {
        return Router::url(['prefix' => false, 'plugin' => false, 'controller' => $controller, 'action' => 'view', $id]);
    }

    /**
     * @var array<int, string>|null
     */
    private ?array $paths = null;

    /**
     * Every node's path, area first.
     *
     * @return array<int, string>
     */
    private function paths(): array
    {
        if ($this->paths === null) {
            /** @var array<int, \App\Model\Entity\Competency> $all */
            $all = $this->competencies()->find('ordered', retired: true)->all()->indexBy('id')->toArray();
            $this->paths = CompetencyPicker::paths($all);
        }

        return $this->paths;
    }

    /**
     * @return \App\Model\Table\CompetenciesTable
     */
    private function competencies(): CompetenciesTable
    {
        /** @var \App\Model\Table\CompetenciesTable */
        return $this->fetchTable('Competencies');
    }
}
