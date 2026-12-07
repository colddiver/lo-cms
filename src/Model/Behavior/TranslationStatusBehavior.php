<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Cake\ORM\Behavior\TranslateBehavior;
use Cake\ORM\Table;

/**
 * A status for each translation of a record, kept in its shadow table row:
 *
 * - `current`: follows the reference text;
 * - `outdated`: the reference text changed since (unless the author marked the change minor);
 * - `review`: produced by a model and not yet confirmed by a person.
 *
 * `translated_from` is the reference revision the translation follows, so the editor and the
 * language sync can show what changed in the reference since. Attach after Translatable and
 * Revisions (it runs after Revisions has written the new revision).
 *
 * Save options:
 * - `minorChange` (bool): the reference changed, but translations stay current;
 * - `translationReview` (list<string>): locales saved as produced by a model, still to review.
 */
class TranslationStatusBehavior extends Behavior
{
    public const CURRENT = 'current';
    public const OUTDATED = 'outdated';
    public const REVIEW = 'review';

    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'priority' => 20,
        'implementedMethods' => [],
        'implementedFinders' => [],
    ];

    /**
     * Note what this save changes, while the entities are still dirty.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $fields = $this->fields();
        $referenceChanged = false;
        foreach ($fields as $field) {
            if ($entity->isDirty($field)) {
                $referenceChanged = true;
            }
        }
        $touched = [];
        foreach ((array)$entity->get('_translations') as $locale => $translation) {
            if (!$translation instanceof EntityInterface) {
                continue;
            }
            foreach ($fields as $field) {
                if ($translation->isDirty($field) && (string)$translation->get($field) !== '') {
                    $touched[] = (string)$locale;
                    break;
                }
            }
        }
        $options['_translationStatus'] = ['referenceChanged' => $referenceChanged, 'touched' => $touched];
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $noted = $options['_translationStatus'] ?? null;
        if (!is_array($noted)) {
            return;
        }
        $id = $entity->get('id');
        $shadow = $this->shadow();
        $number = $this->latestRevision($id);
        $review = array_map('strval', (array)($options['translationReview'] ?? []));
        foreach ($noted['touched'] as $locale) {
            $shadow->updateAll(
                ['translation_status' => in_array($locale, $review, true) ? self::REVIEW : self::CURRENT, 'translated_from' => $number],
                ['id' => $id, 'locale' => $locale],
            );
        }
        if ($entity->isNew() || !$noted['referenceChanged']) {
            return;
        }
        $others = ['id' => $id];
        if ($noted['touched']) {
            $others['locale NOT IN'] = $noted['touched'];
        }
        if (!empty($options['minorChange'])) {
            // Still current: they now follow this revision.
            $shadow->updateAll(['translated_from' => $number], $others + ['translation_status' => self::CURRENT]);
        } else {
            $shadow->updateAll(['translation_status' => self::OUTDATED], $others + ['translation_status IN' => [self::CURRENT, self::REVIEW]]);
        }
    }

    /**
     * A person confirmed these translations: those that needed review are current.
     *
     * @param string|int $id Record id
     * @param list<string> $locales Locales
     * @return void
     */
    public function confirmReviewed(string|int $id, array $locales): void
    {
        if ($locales !== []) {
            $this->shadow()->updateAll(
                ['translation_status' => self::CURRENT],
                ['id' => $id, 'locale IN' => $locales, 'translation_status' => self::REVIEW],
            );
        }
    }

    /**
     * The status of each existing translation of a record.
     *
     * @param string|int $id Record id
     * @return array<string, array{status: string, from: int|null}>
     */
    public function statuses(string|int $id): array
    {
        $out = [];
        $rows = $this->shadow()->find()
            ->select(['locale', 'translation_status', 'translated_from'])
            ->where(['id' => $id])
            ->disableHydration()
            ->all();
        foreach ($rows as $row) {
            $out[(string)$row['locale']] = [
                'status' => (string)$row['translation_status'],
                'from' => $row['translated_from'] === null ? null : (int)$row['translated_from'],
            ];
        }

        return $out;
    }

    /**
     * Labels of the statuses, for pages.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::CURRENT => __('Current'),
            self::OUTDATED => __('Outdated'),
            self::REVIEW => __('Needs review'),
        ];
    }

    /**
     * @return list<string>
     */
    private function fields(): array
    {
        $behavior = $this->table()->getBehavior('Translatable');
        assert($behavior instanceof TranslatableBehavior);

        return $behavior->translatedFields();
    }

    /**
     * @return \Cake\ORM\Table
     */
    private function shadow(): Table
    {
        $translate = $this->table()->getBehavior('Translate');
        assert($translate instanceof TranslateBehavior);

        return $translate->getStrategy()->getTranslationTable();
    }

    /**
     * @param mixed $id Record id
     * @return int|null
     */
    private function latestRevision(mixed $id): ?int
    {
        if (!$this->table()->hasBehavior('Revisions')) {
            return null;
        }
        $revisions = $this->table()->getBehavior('Revisions');
        assert($revisions instanceof RevisionsBehavior);
        $latest = $revisions->findRevisions((string)$id)->where(['status' => RevisionsBehavior::STATUS_PUBLISHED])->first();

        return $latest ? (int)$latest->get('number') : null;
    }
}
