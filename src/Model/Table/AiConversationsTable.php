<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Assistant conversations (App\Service\Assistant\Assistant).
 *
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\AiMessagesTable> $AiMessages
 */
class AiConversationsTable extends Table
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
        $this->hasMany('AiMessages', ['dependent' => true, 'sort' => ['AiMessages.id' => 'ASC']]);
    }
}
