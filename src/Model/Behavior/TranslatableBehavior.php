<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use App\I18n\Locales;
use App\Model\Behavior\Translate\ReferenceShadowTableStrategy;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\I18n\I18n;
use Cake\ORM\Behavior;
use Cake\ORM\Query\SelectQuery;

/**
 * Content translation on top of CakePHP's Translate behaviour (shadow tables).
 *
 * - The main table holds the record's reference language (`reference_locale`).
 * - `<table>_translations` holds every other language.
 * - Reads in the current locale come back translated, falling back to the
 *   reference text, flagged `_untranslated`.
 * - Saves always write the main fields as the reference text; translations are
 *   written through `_translations`. An editor loads a record with `find('forEditing')`:
 *   `find('translations')` alone still puts the current locale's text in the main fields, and a
 *   record read that way saves those fields into that translation.
 */
class TranslatableBehavior extends Behavior
{
    /**
     * Locale given to the Translate behaviour as "default", so that every real
     * locale is looked up in the shadow table and falls back to the main row.
     */
    public const REFERENCE = 'zxx';

    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'fields' => [],
        'priority' => 5,
    ];

    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        $this->table()->addBehavior('Translate', [
            'strategyClass' => ReferenceShadowTableStrategy::class,
            'fields' => $this->getConfig('fields'),
            'defaultLocale' => self::REFERENCE,
            'onlyTranslated' => false,
            'allowEmptyTranslations' => false,
            'validator' => 'translation',
        ]);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if ($entity->isNew() && !$entity->get('reference_locale') && $this->table()->hasField('reference_locale')) {
            $entity->set('reference_locale', Locales::isActive(I18n::getLocale()) ? I18n::getLocale() : Locales::default());
        }
        // Main fields are the reference text unless the caller picked a locale on purpose.
        if (!$entity->get('_locale')) {
            $entity->set('_locale', self::REFERENCE);
            $entity->setDirty('_locale', false);
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity): void
    {
        if ($entity->get('_locale') === self::REFERENCE) {
            $entity->unset('_locale');
        }
    }

    /**
     * A record as an editor needs it: the reference text in the main fields, whatever the
     * interface language, and every translation in `_translations`.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findForEditing(SelectQuery $query): SelectQuery
    {
        return $query->applyOptions(['locale' => self::REFERENCE])->find('translations');
    }

    /**
     * Fields translated for this table.
     *
     * @return list<string>
     */
    public function translatedFields(): array
    {
        return array_values($this->getConfig('fields'));
    }
}
