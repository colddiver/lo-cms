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
 * The organization's terminology, one term per row with its translations ("performance
 * environment" = « environnement de performance »). Sent with every translation so terms stay
 * the same everywhere.
 */
class GlossaryTermsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('term');
        $this->addBehavior('Translatable', ['fields' => ['term']]);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        foreach (['key', 'term'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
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
            $base = substr(strtolower(Text::slug((string)$entity->get('term'))), 0, 90) ?: 'term';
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
            ->notEmptyString('term', __('Write the term.'))
            ->maxLength('term', 255)
            ->allowEmptyString('key')
            ->add('key', 'format', [
                'rule' => ['custom', '/^[a-z0-9]+(?:[-.][a-z0-9]+)*$/'],
                'message' => __('Lower-case letters, digits, hyphens and dots.'),
            ])
            ->allowEmptyString('notes');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        return $validator->allowEmptyString('term');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        return $rules->add($rules->isUnique(['key'], __('This key is already used.')));
    }

    /**
     * Term pairs from one language to another, for the terms that appear in a text.
     *
     * @param string $from Source locale
     * @param string $to Target locale
     * @param string $text The text to translate
     * @return array<string, string> source term => target term
     */
    public function pairs(string $from, string $to, string $text): array
    {
        $pairs = [];
        $haystack = mb_strtolower($text);
        foreach ($this->find('translations')->all() as $term) {
            $in = fn(string $locale): ?string => $term->get('reference_locale') === $locale
                ? (string)$term->get('term')
                : ($term->get('_translations')[$locale]?->get('term') ?: null);
            $source = $in($from);
            $target = $in($to);
            if ($source !== null && $target !== null && str_contains($haystack, mb_strtolower($source))) {
                $pairs[$source] = $target;
            }
        }

        return $pairs;
    }
}
