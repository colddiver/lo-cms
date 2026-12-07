<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * A review of one revision of a courseware document (App\Service\Reviews\Reviews).
 *
 * @property int $id
 * @property string $source
 * @property int $foreign_key
 * @property int $revision_number
 * @property string $status
 * @property string|null $requested_by
 * @property string|null $reviewer_id
 * @property string|null $decided_by
 * @property \Cake\I18n\DateTime|null $decided
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property list<\App\Model\Entity\ReviewComment> $review_comments
 */
class Review extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
