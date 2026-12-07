<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * A row of a course outline: a group (depth 0), a learning activity or learning object in a group
 * (depth 1), or a learning object under the activity above it (depth 2).
 *
 * @property int $id
 * @property int $course_id
 * @property int $depth
 * @property string $type
 * @property int|null $learning_activity_id
 * @property int|null $learning_object_id
 * @property string|null $title Group title, in the course's reference language
 * @property array<string, string>|null $title_translations Group title in other languages
 * @property int $sort_order
 */
class CourseOutlineItem extends Entity
{
    use GroupTitleTrait;

    public const GROUP = 'group';
    public const ACTIVITY = 'learning_activity';
    public const OBJECT = 'learning_object';

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['*' => true, 'id' => false];
}
