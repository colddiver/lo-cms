<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;

/**
 * Edit locks: opening a record for editing takes a lock (15 minutes, renewed
 * while editing) so two authors don't overwrite each other.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\UsersTable> $Users
 */
class EditLocksTable extends Table
{
    public const MINUTES = 15;

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->addBehavior('Footprint');
        $this->belongsTo('Users', ['joinType' => 'LEFT']);
    }

    /**
     * Take or renew the lock on a record.
     *
     * @param string $source Table alias
     * @param string|int $key Record id
     * @param string $userId User taking the lock
     * @return \Cake\Datasource\EntityInterface|null The lock held by someone else, or null when taken
     */
    public function acquire(string $source, string|int $key, string $userId): ?EntityInterface
    {
        return $this->getConnection()->transactional(function () use ($source, $key, $userId) {
            $lock = $this->current($source, $key);
            if ($lock !== null && $lock->get('user_id') !== $userId) {
                return $lock;
            }
            $existing = $this->find()->where(['source' => $source, 'foreign_key' => (string)$key])->first();
            $lock = $existing ?? $this->newEmptyEntity();
            $lock->patch([
                'source' => $source,
                'foreign_key' => (string)$key,
                'user_id' => $userId,
                'expires' => DateTime::now()->addMinutes(self::MINUTES),
            ]);
            $this->saveOrFail($lock, ['atomic' => false]);

            return null;
        });
    }

    /**
     * Release a lock held by this user.
     *
     * @param string $source Table alias
     * @param string|int $key Record id
     * @param string $userId User
     * @return void
     */
    public function release(string $source, string|int $key, string $userId): void
    {
        $this->deleteAll(['source' => $source, 'foreign_key' => (string)$key, 'user_id' => $userId]);
    }

    /**
     * The unexpired lock on a record, if any.
     *
     * @param string $source Table alias
     * @param string|int $key Record id
     * @return \Cake\Datasource\EntityInterface|null
     */
    public function current(string $source, string|int $key): ?EntityInterface
    {
        return $this->find()
            ->contain(['Users'])
            ->where([
                'EditLocks.source' => $source,
                'EditLocks.foreign_key' => (string)$key,
                'EditLocks.expires >' => DateTime::now(),
            ])
            ->first();
    }

    /**
     * Whether this user may save the record (no one else holds the lock).
     *
     * @param string $source Table alias
     * @param string|int $key Record id
     * @param string $userId User
     * @return bool
     */
    public function canSave(string $source, string|int $key, string $userId): bool
    {
        $lock = $this->current($source, $key);

        return $lock === null || $lock->get('user_id') === $userId;
    }
}
