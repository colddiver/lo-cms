<?php
declare(strict_types=1);

namespace App\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Action verbs of the taxonomy. Retired (active = false), never deleted, once in use.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\VerbDomainsTable> $VerbDomains
 */
class VerbsTable extends AppTable
{
    public const COMPLEXITIES = ['low', 'medium', 'high'];

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('name');
        $this->addBehavior('Translatable', ['fields' => ['name', 'definition']]);
        $this->belongsTo('VerbDomains');
    }

    /**
     * Blank rank or complexity means none.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        foreach (['rank', 'complexity'] as $field) {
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
        return $validator
            ->notEmptyString('verb_domain_id')
            ->notEmptyString('key')
            ->add('key', 'format', [
                'rule' => ['custom', '/^[acp]-[a-z0-9-]+$/'],
                'message' => __('Use the domain letter, a hyphen and the verb, such as c-discuss.'),
            ])
            ->notEmptyString('name')
            ->allowEmptyString('definition')
            ->allowEmptyString('rank')
            ->integer('rank')
            ->range('rank', [1, 6])
            ->allowEmptyString('complexity')
            ->inList('complexity', self::COMPLEXITIES)
            ->integer('sort_order');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        return $validator->allowEmptyString('name')->allowEmptyString('definition');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['key'], __('This key is already used.')));
        $rules->add($rules->existsIn('verb_domain_id', 'VerbDomains'));
        $rules->add(function (EntityInterface $verb) {
            $domain = $this->VerbDomains->find()->select(['key'])->where(['id' => $verb->get('verb_domain_id')])->first();
            $key = $domain?->get('key');
            if ($key !== VerbDomainsTable::COGNITIVE && $verb->get('rank') !== null) {
                return __('Only cognitive verbs have a rank.');
            }
            if ($key !== VerbDomainsTable::PSYCHOMOTOR && $verb->get('complexity') !== null) {
                return __('Only psychomotor verbs have a complexity.');
            }

            return true;
        }, 'domainAttributes', ['errorField' => 'verb_domain_id']);

        return $rules;
    }

    /**
     * Active verbs ordered for pickers, grouped by domain.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findPicker(SelectQuery $query): SelectQuery
    {
        return $query
            ->contain(['VerbDomains'])
            ->where([$this->aliasField('active') => true])
            ->orderBy(['VerbDomains.sort_order' => 'ASC', $this->aliasField('sort_order') => 'ASC']);
    }
}
