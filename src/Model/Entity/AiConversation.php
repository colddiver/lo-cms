<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * An assistant conversation, its person's own.
 *
 * @property int $id
 * @property string $user_id
 * @property string $title
 * @property int $input_tokens
 * @property int $output_tokens
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property list<\App\Model\Entity\AiMessage> $ai_messages
 */
class AiConversation extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['title' => true];
}
