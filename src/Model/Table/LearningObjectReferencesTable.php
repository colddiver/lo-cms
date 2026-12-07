<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * The included references, in order.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\LearningObjectsTable> $LearningObjects
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\ReferenceDocumentsTable> $ReferenceDocuments
 */
class LearningObjectReferencesTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('LearningObjects');
        $this->belongsTo('ReferenceDocuments');
    }
}
