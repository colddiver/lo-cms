<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\I18n\Locales;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * The locales the application accepts. Adding a language is a row plus its
 * message catalogue.
 */
class LanguagesTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('name');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('locale', 'create')
            ->notEmptyString('locale')
            ->add('locale', 'format', [
                'rule' => ['custom', '/^[a-z]{2,3}(_[A-Z]{2})?$/'],
                'message' => __('Use a locale such as en_CA or fr_CA.'),
            ])
            ->notEmptyString('name')
            ->integer('sort_order');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['locale'], __('This language already exists.')));
        $rules->addUpdate(function (EntityInterface $entity) {
            return !($entity->get('is_default') && !$entity->get('active'));
        }, 'defaultActive', ['errorField' => 'active', 'message' => __('The default language must stay active.')]);

        return $rules;
    }

    /**
     * Only one default language.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity): void
    {
        if ($entity->get('is_default') && $entity->isDirty('is_default')) {
            $this->updateAll(['is_default' => false], ['id !=' => $entity->get('id')]);
        }
        Locales::clear();
    }

    /**
     * @return void
     */
    public function afterDelete(): void
    {
        Locales::clear();
    }
}
