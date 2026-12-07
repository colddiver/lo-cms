<?php
declare(strict_types=1);

namespace App\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\Utility\Text;
use Cake\Validation\Validator;

/**
 * Competency tables: for one job or role, an ordered list of hierarchy nodes, each with the
 * performance environment required for that job. Versioned with their rows.
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\CompetencyTableItemsTable> $CompetencyTableItems
 * @method \App\Model\Entity\CompetencyTable newEmptyEntity()
 * @method \App\Model\Entity\CompetencyTable newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\CompetencyTable patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\CompetencyTable get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CompetencyTable|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\CompetencyTable saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\CompetencyTable> find(string $type = 'all', mixed ...$args)
 */
class CompetencyTablesTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('title');
        $this->addBehavior('Translatable', ['fields' => ['title', 'job', 'description']]);
        $this->hasMany('CompetencyTableItems', [
            'sort' => ['CompetencyTableItems.sort_order' => 'ASC'],
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
        $this->addBehavior('Revisions', [
            'contain' => ['CompetencyTableItems' => ['fields' => [
                'id', 'competency_table_id', 'competency_id', 'performance_environment_id', 'sort_order',
            ]]],
            'restore' => ['CompetencyTableItems'],
        ]);
    }

    /**
     * Rows arrive in the order they are listed; their position becomes sort_order.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        if (isset($data['competency_table_items']) && is_array($data['competency_table_items'])) {
            $rows = [];
            foreach (array_values($data['competency_table_items']) as $i => $row) {
                if (!empty($row['competency_id'])) {
                    unset($row['id'], $row['competency_table_id']);
                    $rows[] = ['sort_order' => $i + 1] + $row;
                }
            }
            $data['competency_table_items'] = $rows;
        }
        if (isset($data['key']) && is_string($data['key'])) {
            $data['key'] = trim($data['key']);
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (!$entity->get('key')) {
            $base = substr(strtolower(Text::slug((string)$entity->get('title'))), 0, 60) ?: 'table';
            $key = $base;
            $n = 2;
            while ($this->exists(['key' => $key])) {
                $key = $base . '-' . $n++;
            }
            $entity->set('key', $key);
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->notEmptyString('title')
            ->maxLength('title', 255)
            ->allowEmptyString('key')
            ->add('key', 'format', [
                'rule' => ['custom', '/^[a-z0-9]+(?:[-.][a-z0-9]+)*$/'],
                'message' => __('Lower-case letters, digits, hyphens and dots.'),
            ])
            ->allowEmptyString('job')
            ->allowEmptyString('owner')
            ->allowEmptyString('description')
            ->boolean('active');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        return $validator->allowEmptyString('title')->allowEmptyString('job')->allowEmptyString('description');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        return $rules->add($rules->isUnique(['key'], __('This key is already used.')));
    }
}
