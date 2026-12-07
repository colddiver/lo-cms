<?php
declare(strict_types=1);

namespace App\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Validation\Validator;

/**
 * Learning activities: how something is taught and practised. A performance environment, a
 * delivery time, learning strategies, resources, an aim, instructor and learner workbook
 * information, and the learning objects covered, in order.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\PerformanceEnvironmentsTable> $PerformanceEnvironments
 * @property \Cake\ORM\Association\BelongsToMany<\App\Model\Table\LookupsTable> $Strategies
 * @property \Cake\ORM\Association\BelongsToMany<\App\Model\Table\LookupsTable> $Resources
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\LearningActivityObjectsTable> $LearningActivityObjects
 * @method \App\Model\Entity\LearningActivity newEmptyEntity()
 * @method \App\Model\Entity\LearningActivity newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\LearningActivity patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\LearningActivity get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\LearningActivity|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\LearningActivity saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\LearningActivity> find(string $type = 'all', mixed ...$args)
 */
class LearningActivitiesTable extends DocumentsTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('PerformanceEnvironments');
        foreach (['Strategies' => 'learning_activity_strategies', 'Resources' => 'learning_activity_resources'] as $name => $join) {
            $this->belongsToMany($name, [
                'className' => 'Lookups',
                'joinTable' => $join,
                'foreignKey' => 'learning_activity_id',
                'targetForeignKey' => 'lookup_id',
                'sort' => [$name . '.sort_order' => 'ASC'],
            ]);
        }
        $this->hasMany('LearningActivityObjects', [
            'sort' => ['LearningActivityObjects.sort_order' => 'ASC'],
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
    }

    /**
     * @inheritDoc
     */
    public function translatedFields(): array
    {
        return ['title', 'aim', 'instructor_information', 'workbook_information'];
    }

    /**
     * @inheritDoc
     */
    public function markdownFields(): array
    {
        return ['aim', 'instructor_information', 'workbook_information'];
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['learning_activity_units', 'learning_activity_id'];
    }

    /**
     * @inheritDoc
     */
    protected function links(): array
    {
        return [
            'Strategies' => ['fields' => ['Strategies.id', 'Strategies.key']],
            'Resources' => ['fields' => ['Resources.id', 'Resources.key']],
            'LearningActivityObjects' => ['fields' => ['id', 'learning_activity_id', 'learning_object_id', 'sort_order']],
        ];
    }

    /**
     * An activity in a course outline is in use.
     *
     * @inheritDoc
     */
    public function inUse(EntityInterface $entity): bool
    {
        return $this->fetchTable('CourseOutlineItems')->exists(['learning_activity_id' => $entity->get('id')]);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        parent::beforeMarshal($event, $data);
        if (isset($data['learning_activity_objects']) && is_array($data['learning_activity_objects'])) {
            $data['learning_activity_objects'] = LearningObjectsTable::ordered($data['learning_activity_objects'], 'learning_object_id');
        }
        foreach (['performance_environment_id', 'delivery_minutes'] as $field) {
            if (isset($data[$field]) && $data[$field] === '') {
                $data[$field] = null;
            }
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return parent::validationDefault($validator)
            ->allowEmptyString('performance_environment_id')
            ->allowEmptyString('delivery_minutes')
            ->nonNegativeInteger('delivery_minutes', __('Minutes, as a whole number.'))
            ->lessThanOrEqual('delivery_minutes', 100000);
    }
}
