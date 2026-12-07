<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Behavior\RevisionsBehavior;
use App\Model\Behavior\TranslationStatusBehavior;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior\TranslateBehavior;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Base for courseware documents: owned by units (at least one), translated with a status per
 * language, versioned with their links, retired rather than deleted once something uses them.
 *
 * @property \Cake\ORM\Association\BelongsToMany<\App\Model\Table\UnitsTable> $Units
 * @method \App\Model\Entity\Document newEmptyEntity()
 * @method \App\Model\Entity\Document newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Document patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Document get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Document|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Document saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Document> find(string $type = 'all', mixed ...$args)
 */
abstract class DocumentsTable extends AppTable
{
    use LocatorAwareTrait;

    /**
     * Translated fields, title first.
     *
     * @return list<string>
     */
    abstract public function translatedFields(): array;

    /**
     * Rich-text (Markdown) fields, in reading order.
     *
     * @return list<string>
     */
    abstract public function markdownFields(): array;

    /**
     * Join table to units and this table's key in it.
     *
     * @return array{0: string, 1: string}
     */
    abstract protected function unitJoin(): array;

    /**
     * Links kept in revisions and restored with them: association => contain options.
     *
     * @return array<string, mixed>
     */
    protected function links(): array
    {
        return [];
    }

    /**
     * Whether something else uses the document (then it is retired, not deleted).
     *
     * @param \Cake\Datasource\EntityInterface $entity Document
     * @return bool
     */
    abstract public function inUse(EntityInterface $entity): bool;

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('title');
        [$join, $foreignKey] = $this->unitJoin();
        $this->belongsToMany('Units', [
            'joinTable' => $join,
            'foreignKey' => $foreignKey,
            'targetForeignKey' => 'unit_id',
            'sort' => ['Units.sort_order' => 'ASC'],
        ]);
        $this->addBehavior('Translatable', ['fields' => $this->translatedFields()]);
        $links = ['Units' => ['fields' => ['Units.id', 'Units.key']]] + $this->links();
        $this->addBehavior('Revisions', [
            'contain' => $links,
            'restore' => array_keys($links),
            'exclude' => [
                'created', 'modified', 'created_by', 'modified_by', '_locale', '_untranslated',
                '_joinData', 'translation_status', 'translated_from',
            ],
        ]);
        $this->addBehavior('TranslationStatus');
    }

    /**
     * Blank rich text is stored as null.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        foreach ($this->markdownFields() as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && trim($data[$field]) === '') {
                $data[$field] = null;
            }
        }
        if (isset($data['title']) && is_string($data['title'])) {
            $data['title'] = trim($data['title']);
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('title', 'create')
            ->notEmptyString('title', __('A title is required.'))
            ->maxLength('title', 255)
            ->boolean('active');
        foreach ($this->markdownFields() as $field) {
            $validator->allowEmptyString($field);
        }

        return $validator;
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        foreach ($this->translatedFields() as $field) {
            $validator->allowEmptyString($field);
        }

        return $validator->maxLength('title', 255);
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            function (EntityInterface $entity): bool {
                if (!$entity->isNew() && !$entity->isDirty('units')) {
                    return true;
                }

                return count((array)$entity->get('units')) > 0;
            },
            'units',
            ['errorField' => 'units', 'message' => __('Choose at least one unit.')],
        );
        $rules->addDelete(
            fn(EntityInterface $entity): bool => !$this->inUse($entity),
            'inUse',
            ['errorField' => 'id', 'message' => __('This document is used; retire it instead.')],
        );

        return $rules;
    }

    /**
     * A deleted document takes its attachments and its reviews with it.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Document
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity): void
    {
        /** @var \App\Model\Table\AttachmentsTable $attachments */
        $attachments = $this->fetchTable('Attachments');
        $attachments->deleteFor($this->getRegistryAlias(), (int)$entity->get('id'));
        $reviews = $this->fetchTable('Reviews');
        foreach ($reviews->find()->where(['source' => $this->getRegistryAlias(), 'foreign_key' => (int)$entity->get('id')])->all() as $review) {
            $reviews->delete($review);
        }
    }

    /**
     * Documents for a list: retired ones only when asked, optionally of some units, matching
     * every word of a search in the title (in the reader's language or the reference).
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @param bool $retired Include retired documents
     * @param list<int>|null $units Only documents of these units (null: all)
     * @param string $search Words to find in the title
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findListing(SelectQuery $query, bool $retired = false, ?array $units = null, string $search = ''): SelectQuery
    {
        $query->contain(['Units'])->orderByAsc($this->aliasField('title'));
        if (!$retired) {
            $query->where([$this->aliasField('active') => true]);
        }
        if ($units !== null) {
            [$join, $foreignKey] = $this->unitJoin();
            $owned = $this->getConnection()->selectQuery([$foreignKey], $join)->where(['unit_id IN' => $units ?: [0]]);
            $query->where([$this->aliasField('id') . ' IN' => $owned]);
        }
        foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word) . '%';
            $translate = $this->getBehavior('Translate');
            assert($translate instanceof TranslateBehavior);
            $translated = $translate->getStrategy()->getTranslationTable();
            $inTranslation = $translated->find()->select(['id'])->where(['title LIKE' => $like]);
            $query->where(['OR' => [$this->aliasField('title') . ' LIKE' => $like, $this->aliasField('id') . ' IN' => $inTranslation]]);
        }

        return $query;
    }

    /**
     * @return \App\Model\Behavior\RevisionsBehavior
     */
    public function revisions(): RevisionsBehavior
    {
        /** @var \App\Model\Behavior\RevisionsBehavior */
        return $this->getBehavior('Revisions');
    }

    /**
     * @return \App\Model\Behavior\TranslationStatusBehavior
     */
    public function translationStatus(): TranslationStatusBehavior
    {
        /** @var \App\Model\Behavior\TranslationStatusBehavior */
        return $this->getBehavior('TranslationStatus');
    }
}
