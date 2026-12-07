<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * The learning objects an activity covers, in order.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\LearningActivitiesTable> $LearningActivities
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\LearningObjectsTable> $LearningObjects
 */
class LearningActivityObjectsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('LearningActivities');
        $this->belongsTo('LearningObjects');
    }
}
