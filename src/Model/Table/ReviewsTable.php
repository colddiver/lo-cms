<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Reviews of courseware revisions.
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\ReviewCommentsTable> $ReviewComments
 */
class ReviewsTable extends Table
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->belongsTo('Requesters', ['className' => 'Users', 'foreignKey' => 'requested_by', 'joinType' => 'LEFT']);
        $this->belongsTo('Reviewers', ['className' => 'Users', 'foreignKey' => 'reviewer_id', 'joinType' => 'LEFT']);
        $this->belongsTo('Deciders', ['className' => 'Users', 'foreignKey' => 'decided_by', 'joinType' => 'LEFT']);
        $this->hasMany('ReviewComments', ['dependent' => true, 'sort' => ['ReviewComments.id' => 'ASC']]);
    }
}
