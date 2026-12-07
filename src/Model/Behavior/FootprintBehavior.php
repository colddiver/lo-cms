<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use App\Service\CurrentUser;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;

/**
 * Stamps created_by and modified_by with the current user.
 */
class FootprintBehavior extends Behavior
{
    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $userId = CurrentUser::id();
        if ($userId === null) {
            return;
        }
        $table = $this->table();
        if ($entity->isNew() && $table->hasField('created_by') && !$entity->isDirty('created_by')) {
            $entity->set('created_by', $userId);
        }
        if ($table->hasField('modified_by') && !$entity->isDirty('modified_by')) {
            $entity->set('modified_by', $userId);
        }
    }
}
