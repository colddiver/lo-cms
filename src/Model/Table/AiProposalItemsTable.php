<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * The items of the assistant's proposals.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\AiProposalsTable> $AiProposals
 */
class AiProposalItemsTable extends Table
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('AiProposals');
        $this->belongsTo('Deciders', ['className' => 'Users', 'foreignKey' => 'decided_by', 'joinType' => 'LEFT']);
    }
}
