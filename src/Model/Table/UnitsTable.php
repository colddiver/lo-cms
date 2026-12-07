<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Organizational units that own courseware.
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\UnitMembershipsTable> $UnitMemberships
 */
class UnitsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('name');
        $this->addBehavior('Translatable', ['fields' => ['name']]);
        $this->hasMany('UnitMemberships', ['dependent' => true]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->notEmptyString('key')
            ->add('key', 'format', [
                'rule' => ['custom', '/^[a-z0-9][a-z0-9-]*$/'],
                'message' => __('Use lower-case letters, digits and hyphens.'),
            ])
            ->notEmptyString('name')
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
        return $rules->add($rules->isUnique(['key'], __('This key is already used.')));
    }
}
