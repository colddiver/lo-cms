<?php
declare(strict_types=1);

namespace App\Service\Curricula;

use App\Model\Entity\Competency;
use App\Model\Entity\CompetencyTableItem;
use App\Model\Entity\Course;
use App\Model\Entity\Curriculum;
use App\Model\Entity\CurriculumItem;
use App\Model\Table\CompetenciesTable;
use App\Service\Courses\CourseOutline;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * How a curriculum covers its competency table: for each row of the table, which items of the
 * outline give the competency, at which environment, and whether that is enough.
 *
 * - A staffing process or external training gives the competencies it lists, each at its
 *   environment. A course gives the sub-competencies of its learning objects, at the environments
 *   of the activities that teach them (a learning object taught directly in a group has no
 *   environment).
 * - Something given for a node is given for every sub-competency under it.
 * - A row that names a specific or general competency asks for every active sub-competency under
 *   it (or the node itself when it has none).
 * - Environments are compared by their order in the list of environments: one further down the
 *   list meets one above it.
 * - A row is **covered** when every sub-competency it asks for is given at the required
 *   environment or above; **partly covered** when some are given, or given below it; **not
 *   covered** otherwise. A row at N (not applicable) is not counted.
 */
class Coverage
{
    use LocatorAwareTrait;

    public const COVERED = 'covered';
    public const PARTIAL = 'partial';
    public const NONE = 'none';
    public const NOT_APPLICABLE = 'not_applicable';

    /**
     * Environment code that asks for nothing.
     */
    public const NOT_APPLICABLE_CODE = 'N';

    /**
     * @var array<int, array{id: int, parent_id: int|null, level: string, active: bool}>
     */
    private array $tree = [];

    /**
     * @var array<int, list<int>>
     */
    private array $children = [];

    /**
     * Environment rank (position in the list) by id and by code.
     *
     * @var array<int, int>
     */
    private array $rankById = [];

    /**
     * @var array<string, int>
     */
    private array $rankByCode = [];

    /**
     * @var array<int, string>
     */
    private array $codeById = [];

    /**
     * @var list<array<string, mixed>>|null
     */
    private ?array $rows = null;

    /**
     * @param \App\Model\Entity\Curriculum $curriculum Curriculum with its outline rows loaded (records not needed)
     */
    public function __construct(private readonly Curriculum $curriculum)
    {
    }

    /**
     * Status names, in the current locale.
     *
     * @return array<string, string>
     */
    public static function statusNames(): array
    {
        return [
            self::COVERED => __('Covered'),
            self::PARTIAL => __('Partly covered'),
            self::NONE => __('Not covered'),
            self::NOT_APPLICABLE => __('Not applicable'),
        ];
    }

    /**
     * The table's rows, in order, each with its coverage.
     *
     * - `sources`: the outline items that give something the row asks for, each with the
     *   environment codes reached (an empty code: no environment) and how many of the row's
     *   sub-competencies it gives;
     * - `asked`: how many sub-competencies the row asks for; `given` how many are given at all,
     *   `met` how many at the required environment or above;
     * - `short`: for a row above sub-competency level, the sub-competencies not given at the
     *   required environment (records, in tree order).
     *
     * @return list<array{item: \App\Model\Entity\CompetencyTableItem, competency: \App\Model\Entity\Competency, required: string, status: string, asked: int, given: int, met: int, sources: list<array{item: \App\Model\Entity\CurriculumItem, codes: list<string>, count: int}>, short: list<\App\Model\Entity\Competency>}>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $this->loadTree();
        $this->loadEnvironments();
        $provisions = $this->provisions();
        $table = $this->fetchTable('CompetencyTables')->get($this->curriculum->competency_table_id, contain: [
            'CompetencyTableItems' => ['Competencies' => ['Verbs' => ['VerbDomains']], 'PerformanceEnvironments'],
        ]);
        $out = [];
        $items = $this->items();
        foreach ((array)$table->get('competency_table_items') as $tableItem) {
            $competency = $tableItem->get('competency');
            if (!$tableItem instanceof CompetencyTableItem || !$competency instanceof Competency) {
                continue;
            }
            $required = (string)$tableItem->get('performance_environment')?->get('code');
            $requiredRank = $this->rankById[(int)$tableItem->get('performance_environment_id')] ?? PHP_INT_MAX;
            $leaves = $this->leaves((int)$competency->id);
            $sources = [];
            $given = 0;
            $met = 0;
            $short = [];
            foreach ($leaves as $leaf) {
                $best = null;
                $any = false;
                foreach ($this->chain($leaf) as $node) {
                    foreach ($provisions[$node] ?? [] as [$index, $code]) {
                        $any = true;
                        $rank = $code === '' ? -1 : ($this->rankByCode[$code] ?? -1);
                        $best = max($best ?? -1, $rank);
                        $sources[$index]['codes'][$code] = true;
                        $sources[$index]['leaves'][$leaf] = true;
                    }
                }
                $given += $any ? 1 : 0;
                if ($any && $best >= $requiredRank) {
                    $met++;
                } elseif ($leaf !== (int)$competency->id) {
                    $short[] = $leaf;
                }
            }
            if ($required === self::NOT_APPLICABLE_CODE) {
                $status = self::NOT_APPLICABLE;
            } elseif ($leaves && $met === count($leaves)) {
                $status = self::COVERED;
            } elseif ($given > 0) {
                $status = self::PARTIAL;
            } else {
                $status = self::NONE;
            }
            ksort($sources);
            $out[] = [
                'item' => $tableItem,
                'competency' => $competency,
                'required' => $required,
                'status' => $status,
                'asked' => count($leaves),
                'given' => $given,
                'met' => $met,
                'sources' => array_values(array_map(fn(int $index, array $source) => [
                    'item' => $items[$index],
                    'codes' => $this->sortCodes(array_keys($source['codes'])),
                    'count' => count($source['leaves']),
                ], array_keys($sources), $sources)),
                'short' => $short,
            ];
        }

        // The sub-competencies a row is short of, as records for the page.
        $shortIds = array_values(array_unique(array_merge([], ...array_column($out, 'short'))));
        $records = $shortIds ? $this->fetchTable('Competencies')->find('ordered', retired: true)
            ->where(['Competencies.id IN' => $shortIds])->all()->indexBy('id')->toArray() : [];
        foreach ($out as $i => $row) {
            $out[$i]['short'] = array_values(array_filter(
                array_map(fn(int $id) => $records[$id] ?? null, $row['short']),
                fn($record) => $record instanceof Competency,
            ));
        }

        return $this->rows = $out;
    }

    /**
     * Rows per status.
     *
     * @return array<string, int>
     */
    public function summary(): array
    {
        $out = array_fill_keys(array_keys(self::statusNames()), 0);
        foreach ($this->rows() as $row) {
            $out[$row['status']]++;
        }

        return $out;
    }

    /**
     * What each outline item gives: node id => list of [item index, environment code ('' for none)].
     *
     * @return array<int, list<array{0: int, 1: string}>>
     */
    private function provisions(): array
    {
        $items = $this->items();
        $ids = [];
        foreach ($items as $item) {
            $id = $item->recordId();
            if ($id !== null) {
                $ids[$item->type][] = $id;
            }
        }
        $given = [];
        foreach ([CurriculumItem::STAFFING, CurriculumItem::EXTERNAL] as $type) {
            if (empty($ids[$type])) {
                continue;
            }
            /** @var \App\Model\Table\CompetencySourcesTable $sources */
            $sources = $this->fetchTable(CurriculumItem::RECORDS[$type][1]);
            foreach ($sources->coveredRows() as $documentId => $rows) {
                if (in_array($documentId, $ids[$type], true)) {
                    foreach ($rows as $row) {
                        $given[$type][$documentId][] = [$row['competency_id'], $this->codeById[$row['performance_environment_id']] ?? ''];
                    }
                }
            }
        }
        if (!empty($ids[CurriculumItem::COURSE])) {
            $courses = $this->fetchTable('Courses')->find()
                ->contain(['CourseOutlineItems' => [
                    'LearningActivities' => ['PerformanceEnvironments'],
                    'LearningObjects' => ['Competencies'],
                ]])
                ->where(['Courses.id IN' => $ids[CurriculumItem::COURSE]])
                ->all();
            foreach ($courses as $course) {
                assert($course instanceof Course);
                foreach ((new CourseOutline($course))->competencies() as $taught) {
                    foreach ($taught['environments'] ?: [''] as $code) {
                        $given[CurriculumItem::COURSE][(int)$course->id][] = [(int)$taught['competency']->id, $code];
                    }
                }
            }
        }
        $out = [];
        foreach ($items as $index => $item) {
            foreach ($given[$item->type][(int)$item->recordId()] ?? [] as [$node, $code]) {
                $out[$node][] = [$index, $code];
            }
        }

        return $out;
    }

    /**
     * The outline's rows.
     *
     * @return list<\App\Model\Entity\CurriculumItem>
     */
    private function items(): array
    {
        return array_values(array_filter(
            (array)$this->curriculum->get('curriculum_items'),
            fn($item) => $item instanceof CurriculumItem,
        ));
    }

    /**
     * @return void
     */
    private function loadTree(): void
    {
        $rows = $this->fetchTable('Competencies')->find()->select(['id', 'parent_id', 'level', 'active', 'lft'])
            ->orderByAsc('lft')->disableHydration()->all();
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $parent = $row['parent_id'] === null ? null : (int)$row['parent_id'];
            $this->tree[$id] = ['id' => $id, 'parent_id' => $parent, 'level' => (string)$row['level'], 'active' => (bool)$row['active']];
            if ($parent !== null) {
                $this->children[$parent][] = $id;
            }
        }
    }

    /**
     * @return void
     */
    private function loadEnvironments(): void
    {
        $environments = $this->fetchTable('PerformanceEnvironments')->find()->select(['id', 'code'])
            ->orderBy(['sort_order' => 'ASC', 'id' => 'ASC'])->disableHydration()->all();
        foreach (array_values($environments->toList()) as $rank => $row) {
            $this->rankById[(int)$row['id']] = $rank;
            $this->rankByCode[(string)$row['code']] = $rank;
            $this->codeById[(int)$row['id']] = (string)$row['code'];
        }
    }

    /**
     * The sub-competencies a row asks for: the active ones under the node (the node itself for a
     * sub-competency), or the node when there are none.
     *
     * @param int $id Node
     * @return list<int>
     */
    private function leaves(int $id): array
    {
        if (($this->tree[$id]['level'] ?? null) === CompetenciesTable::SUB) {
            return [$id];
        }
        $out = [];
        $stack = $this->children[$id] ?? [];
        while ($stack) {
            $node = array_shift($stack);
            if (!($this->tree[$node]['active'] ?? false)) {
                continue;
            }
            if ($this->tree[$node]['level'] === CompetenciesTable::SUB) {
                $out[] = $node;
            } else {
                array_unshift($stack, ...($this->children[$node] ?? []));
            }
        }

        return $out ?: [$id];
    }

    /**
     * A node and its ancestors.
     *
     * @param int $id Node
     * @return list<int>
     */
    private function chain(int $id): array
    {
        $out = [];
        for ($node = $id; $node !== null && isset($this->tree[$node]); $node = $this->tree[$node]['parent_id']) {
            $out[] = $node;
        }

        return $out;
    }

    /**
     * Codes in the order of the environment list, "no environment" last.
     *
     * @param list<string|int> $codes Codes
     * @return list<string>
     */
    private function sortCodes(array $codes): array
    {
        $codes = array_map('strval', $codes);
        usort($codes, fn(string $a, string $b) => ($a === '' ? PHP_INT_MAX : ($this->rankByCode[$a] ?? PHP_INT_MAX - 1))
            <=> ($b === '' ? PHP_INT_MAX : ($this->rankByCode[$b] ?? PHP_INT_MAX - 1)));

        return $codes;
    }
}
