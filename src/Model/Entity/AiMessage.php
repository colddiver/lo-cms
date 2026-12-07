<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * One stored step of a conversation: the person's message, an answer, a tool call (input and
 * result, cut) or a notice (its key in App\Service\Assistant\Assistant).
 *
 * @property int $id
 * @property int $ai_conversation_id
 * @property string $role
 * @property string|null $content
 * @property string|null $page
 * @property string|null $tool_name
 * @property string|null $tool_input
 * @property int|null $ai_run_id
 * @property \Cake\I18n\DateTime|null $created
 */
class AiMessage extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
