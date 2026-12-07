<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Revisions of versioned records (see RevisionsBehavior).
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\UsersTable> $Authors
 */
class RevisionsTable extends Table
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->addBehavior('Footprint');
        $this->belongsTo('Authors', ['className' => 'Users', 'foreignKey' => 'created_by', 'joinType' => 'LEFT']);
    }
}
