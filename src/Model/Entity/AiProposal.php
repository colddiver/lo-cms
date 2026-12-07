<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * A set of new or changed records the assistant proposed, reviewed item by item.
 *
 * @property int $id
 * @property string $user_id
 * @property int|null $ai_conversation_id
 * @property string $title
 * @property string $status
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property list<\App\Model\Entity\AiProposalItem> $ai_proposal_items
 */
class AiProposal extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
