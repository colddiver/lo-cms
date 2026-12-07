<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Policy\Roles;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Unit-specific rights: a user's role in a unit (instructor).
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\UsersTable> $Users
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\UnitsTable> $Units
 */
class UnitMembershipsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('Users');
        $this->belongsTo('Units');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->notEmptyString('user_id')
            ->notEmptyString('unit_id')
            ->inList('role', array_keys(Roles::unitOptions()));
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('user_id', 'Users'));
        $rules->add($rules->existsIn('unit_id', 'Units'));
        $rules->add($rules->isUnique(['user_id', 'unit_id'], __('This user is already a member of this unit.')));

        return $rules;
    }
}
