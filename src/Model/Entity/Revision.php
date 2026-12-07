<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $source
 * @property string $foreign_key
 * @property int $number
 * @property string $status
 * @property string|null $comment
 * @property string $snapshot
 * @property int|null $restored_from
 * @property int|null $ai_run_id
 * @property \Cake\I18n\DateTime $created
 * @property string|null $created_by
 */
class Revision extends Entity
{
    protected array $_accessible = ['*' => false];

    /**
     * Decoded snapshot.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return json_decode($this->snapshot, true) ?: [];
    }

    /**
     * Whether the content came from an AI suggestion.
     *
     * @return bool
     */
    public function isAiAssisted(): bool
    {
        return $this->ai_run_id !== null;
    }
}
