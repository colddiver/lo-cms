<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Validation\Validator;

/**
 * Verb domains: affective, cognitive, psychomotor.
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\VerbsTable> $Verbs
 */
class VerbDomainsTable extends AppTable
{
    public const COGNITIVE = 'cognitive';
    public const AFFECTIVE = 'affective';
    public const PSYCHOMOTOR = 'psychomotor';

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('name');
        $this->addBehavior('Translatable', ['fields' => ['name']]);
        $this->hasMany('Verbs');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->inList('key', [self::AFFECTIVE, self::COGNITIVE, self::PSYCHOMOTOR])
            ->notEmptyString('name');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        return $validator->allowEmptyString('name');
    }
}
