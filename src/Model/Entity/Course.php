<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * @property string $code
 * @property int|null $duration_minutes
 * @property list<\App\Model\Entity\CourseOutlineItem> $course_outline_items
 * @see \App\Model\Table\CoursesTable
 */
class Course extends Document
{
}
