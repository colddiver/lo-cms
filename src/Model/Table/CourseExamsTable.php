<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * The exams of a course, in order.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CoursesTable> $Courses
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\ExamsTable> $Exams
 */
class CourseExamsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('Courses');
        $this->belongsTo('Exams');
    }
}
