<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * The assistant's proposals.
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\AiProposalItemsTable> $AiProposalItems
 */
class AiProposalsTable extends Table
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->belongsTo('Users');
        $this->belongsTo('AiConversations', ['joinType' => 'LEFT']);
        $this->hasMany('AiProposalItems', ['dependent' => true, 'sort' => ['AiProposalItems.sort_order' => 'ASC']]);
    }
}
