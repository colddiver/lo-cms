<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use App\Service\CurrentUser;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Cake\ORM\Locator\LocatorAwareTrait;
use DateTimeInterface;
use Stringable;

/**
 * Writes every create, update and delete to `audit_logs`: who, when, what,
 * and the before and after values of the fields that changed (translations
 * included). Secrets are never written.
 */
class AuditBehavior extends Behavior
{
    use LocatorAwareTrait;

    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'ignore' => ['created', 'modified', 'created_by', 'modified_by', '_locale', '_untranslated'],
        // Methods are called through getBehavior(), not proxied on the table.
        'implementedMethods' => [],
        'implementedFinders' => [],
        'secret' => [
            'password', 'secret', 'token', 'token_expires', 'api_token', 'login_token',
            'additional_data', 'secret_verified',
        ],
    ];

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (($options['audit'] ?? true) === false) {
            return;
        }
        $changes = [];
        $isNew = $entity->isNew();
        foreach ($this->scalarFields($entity) as $field) {
            if (!$entity->isDirty($field)) {
                continue;
            }
            $after = $entity->get($field);
            $before = $isNew ? null : $entity->getOriginal($field);
            if (!$isNew && $before == $after) {
                continue;
            }
            $changes[$field] = $this->pair($field, $before, $after);
        }
        foreach ((array)$entity->get('_translations') as $locale => $translation) {
            if (!$translation instanceof EntityInterface) {
                continue;
            }
            foreach ($translation->getDirty() as $field) {
                if (in_array($field, ['id', 'locale'], true)) {
                    continue;
                }
                $before = $translation->isNew() ? null : $translation->getOriginal($field);
                $after = $translation->get($field);
                if ($before != $after) {
                    $changes["{$field}@{$locale}"] = ['before' => $before, 'after' => $after];
                }
            }
        }
        if (!$isNew && !$changes) {
            return;
        }
        $this->write($entity, $isNew ? 'create' : 'update', $changes);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (($options['audit'] ?? true) === false) {
            return;
        }
        $changes = [];
        foreach ($this->scalarFields($entity) as $field) {
            $changes[$field] = $this->pair($field, $entity->get($field), null);
        }
        $this->write($entity, 'delete', $changes);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return list<string>
     */
    protected function scalarFields(EntityInterface $entity): array
    {
        $columns = $this->table()->getSchema()->columns();
        $ignore = $this->getConfig('ignore');

        return array_values(array_filter($columns, fn($c) => !in_array($c, $ignore, true)));
    }

    /**
     * @param string $field Field
     * @param mixed $before Before
     * @param mixed $after After
     * @return array{before: mixed, after: mixed}
     */
    protected function pair(string $field, mixed $before, mixed $after): array
    {
        if (in_array($field, $this->getConfig('secret'), true)) {
            return ['before' => $before === null ? null : '***', 'after' => $after === null ? null : '***'];
        }

        return ['before' => $this->plain($before), 'after' => $this->plain($after)];
    }

    /**
     * @param mixed $value Value
     * @return mixed
     */
    protected function plain(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }
        if ($value instanceof Stringable) {
            return (string)$value;
        }
        if (is_object($value)) {
            return json_decode((string)json_encode($value), true);
        }

        return $value;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param string $action create, update or delete
     * @param array<string, mixed> $changes Changes
     * @return void
     */
    protected function write(EntityInterface $entity, string $action, array $changes): void
    {
        $key = $entity->get((string)current((array)$this->table()->getPrimaryKey()));
        $logs = $this->fetchTable('AuditLogs');
        $log = $logs->newEntity([
            'user_id' => CurrentUser::id(),
            'source' => $this->table()->getRegistryAlias(),
            'foreign_key' => (string)$key,
            'action' => $action,
            'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
        ], ['accessibleFields' => ['*' => true]]);
        $logs->saveOrFail($log, ['atomic' => false]);
    }
}
