<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\User;
use App\Policy\Roles;
use Cake\Validation\Validator;
use CakeDC\Users\Model\Table\UsersTable as BaseUsersTable;
use DateTimeZone;

/**
 * Application users: CakeDC/Users' table plus locale, time zone and unit memberships.
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\UnitMembershipsTable> $UnitMemberships
 */
class UsersTable extends BaseUsersTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setAlias('Users');
        $this->setEntityClass(User::class);
        $this->hasMany('UnitMemberships', [
            'className' => 'UnitMemberships',
            'foreignKey' => 'user_id',
            'dependent' => true,
        ]);
        $this->addBehavior('Audit');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator = parent::validationDefault($validator);
        $validator
            ->allowEmptyString('locale')
            ->add('locale', 'valid', [
                'rule' => fn($value) => (bool)preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', (string)$value),
                'message' => __('Choose a language from the list.'),
            ])
            ->allowEmptyString('timezone')
            ->add('timezone', 'valid', [
                'rule' => fn($value) => in_array($value, DateTimeZone::listIdentifiers(), true),
                'message' => __('Choose a time zone from the list.'),
            ])
            ->add('role', 'valid', [
                'rule' => ['inList', Roles::all()],
                'message' => __('Choose a role from the list.'),
            ]);

        return $validator;
    }
}
