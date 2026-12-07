<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * The steps of assistant conversations.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\AiConversationsTable> $AiConversations
 */
class AiMessagesTable extends Table
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('AiConversations');
    }
}
