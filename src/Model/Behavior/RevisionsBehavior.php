<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use App\Model\Entity\Revision;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\Behavior;
use Cake\ORM\Behavior\TranslateBehavior;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use RuntimeException;

/**
 * Versioning: every save writes a revision (number, author, comment, JSON
 * snapshot of the record, its translations and its links). Revisions can be
 * listed, compared and restored. An author can also save a draft: a revision
 * with status `draft` that leaves the record (the published version) untouched.
 *
 * Use through `$table->getBehavior('Revisions')`.
 *
 * Save options:
 * - `revision` (bool, default true): write a revision for this save.
 * - `revisionComment` (string): the author's comment.
 * - `aiRunId` (int): the AI run the saved content came from ("AI-assisted").
 */
class RevisionsBehavior extends Behavior
{
    use LocatorAwareTrait;

    public const STATUS_PUBLISHED = 'published';
    public const STATUS_DRAFT = 'draft';

    /**
     * - contain: associations included in the snapshot (links).
     * - restore: associations written back on restore (patched with the snapshot).
     * - exclude: fields left out of the snapshot.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'contain' => [],
        'restore' => [],
        'exclude' => ['created', 'modified', 'created_by', 'modified_by', '_locale', '_untranslated'],
        // Methods are called through getBehavior(), not proxied on the table.
        'implementedMethods' => [],
        'implementedFinders' => [],
    ];

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (($options['revision'] ?? true) === false) {
            return;
        }
        // Associated records (translations, links) are saved before afterSave,
        // inside the same transaction, so the snapshot sees all of them.
        $id = $entity->get($this->primaryKey());
        $this->writeRevision($id, self::STATUS_PUBLISHED, $this->snapshot($id), $options['revisionComment'] ?? null, [
            'ai_run_id' => $options['aiRunId'] ?? null,
            'restored_from' => $options['restoredFrom'] ?? null,
        ]);
    }

    /**
     * The record as stored: fields, translations and configured links.
     *
     * @param string|int $id Primary key
     * @return array<string, mixed>
     */
    public function snapshot(string|int $id): array
    {
        $table = $this->table();
        $query = $table->find()->where([$table->aliasField($this->primaryKey()) => $id]);
        if ($table->hasBehavior('Translate')) {
            // The reference text, not the current locale's, whatever language the save came from.
            $finder = $table->hasBehavior('Translatable') ? 'forEditing' : 'translations';
            $query = $table->find($finder)->where([$table->aliasField($this->primaryKey()) => $id]);
        }
        if ($this->getConfig('contain')) {
            $query->contain($this->getConfig('contain'));
        }
        $record = $query->firstOrFail();

        return $this->normalize($record);
    }

    /**
     * Keep the proposed version of a record as a draft revision without
     * touching the published record.
     *
     * @param \Cake\Datasource\EntityInterface $entity Patched entity (not saved)
     * @param string|null $comment Comment
     * @param array<string, mixed> $extra ai_run_id
     * @return \App\Model\Entity\Revision
     */
    public function saveDraft(EntityInterface $entity, ?string $comment = null, array $extra = []): Revision
    {
        if ($entity->isNew()) {
            throw new RuntimeException('A draft needs a saved record; save the first version, then draft.');
        }
        if ($entity->getErrors()) {
            throw new RuntimeException('The draft has validation errors.');
        }

        return $this->writeRevision($entity->get($this->primaryKey()), self::STATUS_DRAFT, $this->normalize($entity), $comment, $extra);
    }

    /**
     * The newest draft, if it is newer than the newest published revision.
     *
     * @param string|int $id Primary key
     * @return \App\Model\Entity\Revision|null
     */
    public function latestDraft(string|int $id): ?Revision
    {
        /** @var \App\Model\Entity\Revision|null $latest */
        $latest = $this->findRevisions($id)->first();

        return $latest && $latest->status === self::STATUS_DRAFT ? $latest : null;
    }

    /**
     * Revisions of a record, newest first.
     *
     * @param string|int $id Primary key
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findRevisions(string|int $id): SelectQuery
    {
        return $this->fetchTable('Revisions')->find()
            ->where(['source' => $this->table()->getRegistryAlias(), 'foreign_key' => (string)$id])
            ->orderByDesc('number');
    }

    /**
     * Field-by-field comparison of two revisions.
     *
     * @param string|int $id Primary key
     * @param int $from Older revision number
     * @param int $to Newer revision number
     * @return array<string, array{from: mixed, to: mixed, changed: bool}>
     */
    public function compareRevisions(string|int $id, int $from, int $to): array
    {
        $a = $this->flatten($this->revision($id, $from)->data());
        $b = $this->flatten($this->revision($id, $to)->data());
        $result = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $key) {
            $result[$key] = ['from' => $a[$key] ?? null, 'to' => $b[$key] ?? null, 'changed' => ($a[$key] ?? null) !== ($b[$key] ?? null)];
        }
        ksort($result);

        return $result;
    }

    /**
     * Write a revision's content back to the record, as a new revision.
     *
     * @param string|int $id Primary key
     * @param int $number Revision number to restore
     * @param string|null $comment Comment
     * @return \Cake\Datasource\EntityInterface
     */
    public function restoreRevision(string|int $id, int $number, ?string $comment = null): EntityInterface
    {
        $table = $this->table();
        $data = $this->revision($id, $number)->data();
        $pk = $this->primaryKey();
        unset($data[$pk]);

        $query = $table->find()->where([$table->aliasField($pk) => $id]);
        if ($table->hasBehavior('Translate')) {
            // The reference text, not the current locale's, whatever language the save came from.
            $finder = $table->hasBehavior('Translatable') ? 'forEditing' : 'translations';
            $query = $table->find($finder)->where([$table->aliasField($pk) => $id]);
        }
        $restore = (array)$this->getConfig('restore');
        if ($restore) {
            $query->contain($restore);
        }
        $entity = $query->firstOrFail();

        $translations = $data['_translations'] ?? [];
        unset($data['_translations']);
        $entity = $table->patchEntity($entity, $this->patchData($data), [
            'accessibleFields' => ['*' => true],
            'associated' => $restore,
        ]);
        if ($table->hasBehavior('Translate')) {
            $existing = (array)$entity->get('_translations');
            foreach ($translations as $locale => $values) {
                unset($values['id'], $values['locale']);
                if (isset($existing[$locale])) {
                    $existing[$locale]->patch($values);
                } else {
                    $translate = $table->getBehavior('Translate');
                    assert($translate instanceof TranslateBehavior);
                    $shadow = $translate->getStrategy()->getTranslationTable();
                    $existing[$locale] = $shadow->newEntity($values + ['locale' => $locale], ['accessibleFields' => ['*' => true]]);
                }
            }
            $entity->set('_translations', $existing);
        }
        $table->saveOrFail($entity, [
            'revisionComment' => $comment ?? __('Restored revision {0}', $number),
            'restoredFrom' => $number,
            'associated' => $restore,
        ]);

        return $entity;
    }

    /**
     * A snapshot as data for patchEntity(): the table's columns and the restorable links, with
     * many-to-many links as `_ids`. Translations are left out (see restoreRevision()); an editor
     * loading a draft passes them on as `_translations`.
     *
     * @param array<string, mixed> $data Snapshot
     * @return array<string, mixed>
     */
    public function patchData(array $data): array
    {
        $table = $this->table();
        $restore = (array)$this->getConfig('restore');
        $associations = [];
        foreach ($table->associations() as $association) {
            $property = $association->getProperty();
            if (!array_key_exists($property, $data)) {
                continue;
            }
            if (in_array($association->getName(), $restore, true)) {
                $rows = (array)$data[$property];
                $associations[$property] = $association instanceof BelongsToMany
                    ? ['_ids' => array_values(array_map(fn($row) => $row['id'] ?? null, $rows))]
                    : $rows;
            }
            unset($data[$property]);
        }
        unset($data[$this->primaryKey()], $data['_translations']);

        return array_intersect_key($data, array_flip($table->getSchema()->columns())) + $associations;
    }

    /**
     * A revision of the record.
     *
     * @param string|int $id Primary key
     * @param int $number Revision number
     * @return \App\Model\Entity\Revision
     */
    public function getRevision(string|int $id, int $number): Revision
    {
        return $this->revision($id, $number);
    }

    /**
     * @param string|int $id Primary key
     * @param int $number Revision number
     * @return \App\Model\Entity\Revision
     */
    protected function revision(string|int $id, int $number): Revision
    {
        /** @var \App\Model\Entity\Revision */
        return $this->findRevisions($id)->where(['number' => $number])->firstOrFail();
    }

    /**
     * @param string|int $id Primary key
     * @param string $status published or draft
     * @param array<string, mixed> $snapshot Snapshot
     * @param string|null $comment Comment
     * @param array<string, mixed> $extra Extra fields
     * @return \App\Model\Entity\Revision
     */
    protected function writeRevision(string|int $id, string $status, array $snapshot, ?string $comment, array $extra = []): Revision
    {
        $revisions = $this->fetchTable('Revisions');
        $source = $this->table()->getRegistryAlias();
        $last = $revisions->find()
            ->select(['n' => $revisions->find()->func()->max('number')])
            ->where(['source' => $source, 'foreign_key' => (string)$id])
            ->disableHydration()
            ->first();
        /** @var \App\Model\Entity\Revision $revision */
        $revision = $revisions->newEntity([
            'source' => $source,
            'foreign_key' => (string)$id,
            'number' => (int)($last['n'] ?? 0) + 1,
            'status' => $status,
            'comment' => $comment !== null && $comment !== '' ? mb_substr($comment, 0, 500) : null,
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ] + array_filter($extra, fn($v) => $v !== null), ['accessibleFields' => ['*' => true]]);
        $revisions->saveOrFail($revision, ['atomic' => false]);

        return $revision;
    }

    /**
     * Entity to plain array, dropping volatile fields.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return array<string, mixed>
     */
    protected function normalize(EntityInterface $entity): array
    {
        $exclude = $this->getConfig('exclude');
        $data = json_decode((string)json_encode($entity->toArray(), JSON_UNESCAPED_UNICODE), true) ?: [];
        $strip = function (array $row) use (&$strip, $exclude): array {
            foreach ($exclude as $field) {
                unset($row[$field]);
            }
            foreach ($row as $k => $v) {
                if (is_array($v)) {
                    $row[$k] = $strip($v);
                }
            }

            return $row;
        };

        return $strip($data);
    }

    /**
     * @param array<string, mixed> $data Nested data
     * @param string $prefix Key prefix
     * @return array<string, mixed>
     */
    protected function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = $prefix === '' ? (string)$k : $prefix . '.' . $k;
            if (is_array($v)) {
                $out += $this->flatten($v, $key);
            } else {
                $out[$key] = $v;
            }
        }

        return $out;
    }

    /**
     * @return string
     */
    protected function primaryKey(): string
    {
        return (string)current((array)$this->table()->getPrimaryKey());
    }
}
