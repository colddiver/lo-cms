<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Administrable lists. Learning strategies are two levels (strategy › method);
 * resources are one level.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\LookupsTable> $ParentLookups
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\LookupsTable> $ChildLookups
 */
class LookupsTable extends AppTable
{
    public const LEARNING_STRATEGY = 'learning_strategy';
    public const RESOURCE = 'resource';

    /**
     * Levels allowed per type.
     *
     * @var array<string, int>
     */
    public const DEPTH = [self::LEARNING_STRATEGY => 2, self::RESOURCE => 1];

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('name');
        $this->addBehavior('Translatable', ['fields' => ['name']]);
        $this->belongsTo('ParentLookups', ['className' => 'Lookups', 'foreignKey' => 'parent_id']);
        $this->hasMany('ChildLookups', [
            'className' => 'Lookups',
            'foreignKey' => 'parent_id',
            'sort' => ['ChildLookups.sort_order' => 'ASC'],
        ]);
    }

    /**
     * Type names in the current locale.
     *
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        return [
            self::LEARNING_STRATEGY => __('Learning strategies'),
            self::RESOURCE => __('Resources'),
        ];
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->inList('type', array_keys(self::DEPTH))
            ->notEmptyString('key')
            ->add('key', 'format', [
                'rule' => ['custom', '/^[a-z0-9][a-z0-9-]*$/'],
                'message' => __('Use lower-case letters, digits and hyphens.'),
            ])
            ->notEmptyString('name')
            ->allowEmptyString('parent_id')
            ->integer('sort_order');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        return $validator->allowEmptyString('name');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['type', 'key'], __('This key is already used in this list.')));
        $rules->add(function (EntityInterface $lookup) {
            $parentId = $lookup->get('parent_id');
            if ($parentId === null) {
                return true;
            }
            $parent = $this->find()->select(['type', 'parent_id'])->where(['id' => $parentId])->first();
            if ($parent === null || $parent->get('type') !== $lookup->get('type')) {
                return __('The parent must be in the same list.');
            }
            if ((self::DEPTH[$lookup->get('type')] ?? 1) < 2 || $parent->get('parent_id') !== null) {
                return __('This list does not allow another level.');
            }

            return true;
        }, 'depth', ['errorField' => 'parent_id']);

        return $rules;
    }

    /**
     * Top-level entries of one list with their children.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @param string $list Lookup type
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findTree(SelectQuery $query, string $list): SelectQuery
    {
        return $query
            ->where([$this->aliasField('type') => $list, $this->aliasField('parent_id') . ' IS' => null])
            ->contain(['ChildLookups'])
            ->orderBy([$this->aliasField('sort_order') => 'ASC']);
    }
}
