<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\CurriculumItem;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;

/**
 * Base for the documents that give competencies outside the courses: external training and
 * staffing processes. Each lists the competencies it gives, in order, each at a performance
 * environment (`covered_competencies`), saved and versioned with the document. A curriculum that
 * puts one in its outline makes it "in use".
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\CoveredCompetenciesTable> $CoveredCompetencies
 */
abstract class CompetencySourcesTable extends DocumentsTable
{
    /**
     * The table of covered competencies (its registry alias) and this table's key in it.
     *
     * @return array{0: string, 1: string}
     */
    abstract protected function coveredJoin(): array;

    /**
     * This type in a curriculum outline (a CurriculumItem type).
     *
     * @return string
     */
    abstract public function curriculumType(): string;

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        [$className, $foreignKey] = $this->coveredJoin();
        // The table is given, not looked up by the alias: each type has its own behind the same name.
        $this->hasMany('CoveredCompetencies', [
            'targetTable' => $this->fetchTable($className),
            'foreignKey' => $foreignKey,
            'propertyName' => 'covered_competencies',
            'sort' => [$className . '.sort_order' => 'ASC'],
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
    }

    /**
     * @inheritDoc
     */
    public function translatedFields(): array
    {
        return ['title', 'description'];
    }

    /**
     * @inheritDoc
     */
    public function markdownFields(): array
    {
        return ['description'];
    }

    /**
     * @inheritDoc
     */
    protected function links(): array
    {
        [, $foreignKey] = $this->coveredJoin();

        return ['CoveredCompetencies' => ['fields' => ['id', $foreignKey, 'competency_id', 'performance_environment_id', 'sort_order']]];
    }

    /**
     * Used by a curriculum.
     *
     * @inheritDoc
     */
    public function inUse(EntityInterface $entity): bool
    {
        $field = CurriculumItem::RECORDS[$this->curriculumType()][0];

        return $this->fetchTable('CurriculumItems')->exists([$field => $entity->get('id')]);
    }

    /**
     * Rows arrive in the order they are listed; a row without a competency is dropped.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        parent::beforeMarshal($event, $data);
        if (isset($data['covered_competencies']) && is_array($data['covered_competencies'])) {
            $rows = [];
            foreach (array_values($data['covered_competencies']) as $row) {
                if (is_array($row) && !empty($row['competency_id'])) {
                    $rows[] = [
                        'competency_id' => (int)$row['competency_id'],
                        'performance_environment_id' => ($row['performance_environment_id'] ?? '') === '' ? null : (int)$row['performance_environment_id'],
                        'sort_order' => count($rows) + 1,
                    ];
                }
            }
            $data['covered_competencies'] = $rows;
        }
    }

    /**
     * Ids of the documents that give each of these competencies, with the environment.
     *
     * @return array<int, list<array{competency_id: int, performance_environment_id: int}>> Document id => rows
     */
    public function coveredRows(): array
    {
        [, $foreignKey] = $this->coveredJoin();
        $out = [];
        foreach ($this->CoveredCompetencies->find()->select([$foreignKey, 'competency_id', 'performance_environment_id'])->disableHydration()->all() as $row) {
            $out[(int)$row[$foreignKey]][] = [
                'competency_id' => (int)$row['competency_id'],
                'performance_environment_id' => (int)$row['performance_environment_id'],
            ];
        }

        return $out;
    }
}
