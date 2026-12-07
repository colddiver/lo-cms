<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Curriculum;
use App\Model\Entity\CurriculumItem;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Curricula: the competency table they lead to, a description, how the competencies are
 * maintained, and an outline of groups, staffing processes, external training and courses: how
 * each competency of the table is acquired.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CompetencyTablesTable> $CompetencyTables
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\CurriculumItemsTable> $CurriculumItems
 * @method \App\Model\Entity\Curriculum newEmptyEntity()
 * @method \App\Model\Entity\Curriculum get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class CurriculaTable extends DocumentsTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(Curriculum::class);
        $this->belongsTo('CompetencyTables');
        $this->hasMany('CurriculumItems', [
            'sort' => ['CurriculumItems.sort_order' => 'ASC'],
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
    }

    /**
     * @inheritDoc
     */
    public function translatedFields(): array
    {
        return ['title', 'description', 'maintenance'];
    }

    /**
     * @inheritDoc
     */
    public function markdownFields(): array
    {
        return ['description', 'maintenance'];
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['curriculum_units', 'curriculum_id'];
    }

    /**
     * @inheritDoc
     */
    protected function links(): array
    {
        return [
            'CurriculumItems' => ['fields' => [
                'id', 'curriculum_id', 'depth', 'type', 'staffing_process_id', 'external_training_id', 'course_id',
                'title', 'title_translations', 'sort_order',
            ]],
        ];
    }

    /**
     * Nothing uses a curriculum.
     *
     * @inheritDoc
     */
    public function inUse(EntityInterface $entity): bool
    {
        return false;
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        parent::beforeMarshal($event, $data);
        if (isset($data['curriculum_items']) && is_array($data['curriculum_items'])) {
            $data['curriculum_items'] = CurriculumItemsTable::normalize($data['curriculum_items']);
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return parent::validationDefault($validator)
            ->requirePresence('competency_table_id', 'create')
            ->notEmptyString('competency_table_id', __('Choose the competency table this curriculum leads to.'))
            ->integer('competency_table_id');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules = parent::buildRules($rules);
        $rules->add($rules->existsIn('competency_table_id', 'CompetencyTables', __('Choose the competency table this curriculum leads to.')));
        $rules->add(
            function (EntityInterface $entity): bool {
                foreach ((array)$entity->get('curriculum_items') as $item) {
                    if ($item->get('type') === CurriculumItem::GROUP && trim((string)$item->get('title')) === '') {
                        return false;
                    }
                }

                return true;
            },
            'groupTitles',
            ['errorField' => 'curriculum_items', 'message' => __('Every group of the outline needs a title.')],
        );

        return $rules;
    }

    /**
     * Curricula whose outline holds a record.
     *
     * @param string $type A CurriculumItem type (not a group)
     * @param int $id The record
     * @return list<\App\Model\Entity\Curriculum>
     */
    public function using(string $type, int $id): array
    {
        $field = CurriculumItem::RECORDS[$type][0];
        $ids = $this->CurriculumItems->find()->select(['curriculum_id'])->where([$field => $id]);

        /** @var list<\App\Model\Entity\Curriculum> */
        return $this->find()->where(['Curricula.id IN' => $ids])->orderByAsc('Curricula.title')->all()->toList();
    }
}
