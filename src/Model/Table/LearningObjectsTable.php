<?php
declare(strict_types=1);

namespace App\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Learning objects: built around one sub-competency, with reference information (for learners),
 * instructor information and learner workbook information, and the references they include, in
 * order.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CompetenciesTable> $Competencies
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\LearningObjectReferencesTable> $LearningObjectReferences
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\LearningActivityObjectsTable> $LearningActivityObjects
 * @method \App\Model\Entity\LearningObject newEmptyEntity()
 * @method \App\Model\Entity\LearningObject newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\LearningObject patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\LearningObject get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\LearningObject|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\LearningObject saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\LearningObject> find(string $type = 'all', mixed ...$args)
 */
class LearningObjectsTable extends DocumentsTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('Competencies');
        $this->hasMany('LearningObjectReferences', [
            'sort' => ['LearningObjectReferences.sort_order' => 'ASC'],
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
        $this->hasMany('LearningActivityObjects');
    }

    /**
     * @inheritDoc
     */
    public function translatedFields(): array
    {
        return ['title', 'reference_information', 'instructor_information', 'workbook_information'];
    }

    /**
     * @inheritDoc
     */
    public function markdownFields(): array
    {
        return ['reference_information', 'instructor_information', 'workbook_information'];
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['learning_object_units', 'learning_object_id'];
    }

    /**
     * @inheritDoc
     */
    protected function links(): array
    {
        return ['LearningObjectReferences' => ['fields' => ['id', 'learning_object_id', 'reference_document_id', 'sort_order']]];
    }

    /**
     * @inheritDoc
     */
    public function inUse(EntityInterface $entity): bool
    {
        return $this->LearningActivityObjects->exists(['learning_object_id' => $entity->get('id')])
            || $this->fetchTable('CourseOutlineItems')->exists(['learning_object_id' => $entity->get('id')]);
    }

    /**
     * Included references arrive in order; their position becomes sort_order.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        parent::beforeMarshal($event, $data);
        if (isset($data['learning_object_references']) && is_array($data['learning_object_references'])) {
            $data['learning_object_references'] = self::ordered($data['learning_object_references'], 'reference_document_id');
        }
    }

    /**
     * Rows of an ordered link: kept when they name a record, once each, numbered in order.
     *
     * @param array<mixed> $rows Submitted rows
     * @param string $field The linked record's key
     * @return list<array<string, mixed>>
     */
    public static function ordered(array $rows, string $field): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            $id = is_array($row) ? (int)($row[$field] ?? 0) : (int)$row;
            if ($id > 0 && !isset($seen[$id])) {
                $seen[$id] = true;
                $out[] = [$field => $id, 'sort_order' => count($out) + 1];
            }
        }

        return $out;
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return parent::validationDefault($validator)
            ->requirePresence('competency_id', 'create')
            ->notEmptyString('competency_id', __('Choose the sub-competency this learning object is built around.'));
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules = parent::buildRules($rules);
        $rules->add(
            fn(EntityInterface $entity): bool => $this->Competencies->exists([
                'id' => $entity->get('competency_id'),
                'level' => CompetenciesTable::SUB,
            ]),
            'subCompetency',
            ['errorField' => 'competency_id', 'message' => __('A learning object is built around a sub-competency.')],
        );

        return $rules;
    }
}
