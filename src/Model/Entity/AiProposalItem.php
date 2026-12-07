<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * One new or changed record of a proposal (App\Service\Assistant\Proposals).
 *
 * @property int $id
 * @property int $ai_proposal_id
 * @property string $record_source
 * @property int|null $record_id
 * @property string $action
 * @property string $payload JSON
 * @property string|null $base JSON
 * @property string|null $note
 * @property string $status
 * @property int|null $ai_run_id
 * @property int|null $result_id
 * @property string|null $decided_by
 * @property \Cake\I18n\DateTime|null $decided
 * @property int $sort_order
 * @property \App\Model\Entity\AiProposal|null $ai_proposal
 */
class AiProposalItem extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [];

    /**
     * The fields proposed.
     *
     * @return array<string, mixed>
     */
    public function payloadData(): array
    {
        $data = json_decode($this->payload, true);

        return is_array($data) ? $data : [];
    }

    /**
     * For a change: the proposed fields as they were when it was proposed.
     *
     * @return array<string, mixed>
     */
    public function baseData(): array
    {
        $data = json_decode((string)$this->base, true);

        return is_array($data) ? $data : [];
    }
}
