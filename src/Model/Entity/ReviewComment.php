<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * One entry in a review's thread: the request, a comment, or the decision, with the revision it
 * was about.
 *
 * @property int $id
 * @property int $review_id
 * @property string|null $user_id
 * @property int|null $revision_number
 * @property string $kind
 * @property string|null $body
 * @property \Cake\I18n\DateTime|null $created
 */
class ReviewComment extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
