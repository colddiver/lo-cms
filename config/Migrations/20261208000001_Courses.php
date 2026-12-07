<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Phase 4: courses. A course is a courseware document with a code, its texts, a planned duration,
 * prerequisite courses, exams in order and an outline.
 *
 * The outline is a flat list in reading order, each row at a depth: 0 a group (module), 1 a learning
 * activity or learning object in the group, 2 a learning object under the activity above it. Rows
 * have no parent key, so a revision restores the outline by rewriting the rows as they were. A
 * group's title is written in the course's reference language, with the other languages in
 * `title_translations` (JSON, locale => title).
 */
class Courses extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->stamped('courses')
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addColumn('code', 'string', ['limit' => 30])
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('duration_minutes', 'integer', ['null' => true, 'default' => null])
            ->addColumn('introduction', 'text', ['null' => true, 'default' => null])
            ->addColumn('summary', 'text', ['null' => true, 'default' => null])
            ->addColumn('course_standards', 'text', ['null' => true, 'default' => null])
            ->addColumn('training_standards', 'text', ['null' => true, 'default' => null])
            ->addColumn('schedule', 'text', ['null' => true, 'default' => null])
            ->addIndex(['code'], ['unique' => true])
            ->create();

        $translations = $this->table('courses_translations', ['id' => false, 'primary_key' => ['id', 'locale']])
            ->addColumn('id', 'integer')
            ->addColumn('locale', 'string', ['limit' => 10])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => true, 'default' => null]);
        foreach (['introduction', 'summary', 'course_standards', 'training_standards', 'schedule'] as $field) {
            $translations->addColumn($field, 'text', ['null' => true, 'default' => null]);
        }
        $translations->addColumn('translation_status', 'string', ['limit' => 16, 'default' => 'current'])
            ->addColumn('translated_from', 'integer', ['null' => true, 'default' => null])
            ->addForeignKey('id', 'courses', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->table('course_units')
            ->addColumn('course_id', 'integer')
            ->addColumn('unit_id', 'integer')
            ->addForeignKey('course_id', 'courses', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('unit_id', 'units', 'id', ['delete' => 'RESTRICT'])
            ->addIndex(['course_id', 'unit_id'], ['unique' => true])
            ->create();

        $this->table('course_prerequisites')
            ->addColumn('course_id', 'integer')
            ->addColumn('prerequisite_course_id', 'integer')
            ->addForeignKey('course_id', 'courses', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('prerequisite_course_id', 'courses', 'id', ['delete' => 'RESTRICT'])
            ->addIndex(['course_id', 'prerequisite_course_id'], ['unique' => true])
            ->create();

        $this->stamped('course_exams')
            ->addColumn('course_id', 'integer')
            ->addColumn('exam_id', 'integer')
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addForeignKey('course_id', 'courses', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('exam_id', 'exams', 'id', ['delete' => 'RESTRICT'])
            ->create();

        $this->stamped('course_outline_items')
            ->addColumn('course_id', 'integer')
            ->addColumn('depth', 'integer', ['default' => 0])
            ->addColumn('type', 'string', ['limit' => 20])
            ->addColumn('learning_activity_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('learning_object_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('title_translations', 'text', ['null' => true, 'default' => null])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addForeignKey('course_id', 'courses', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('learning_activity_id', 'learning_activities', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('learning_object_id', 'learning_objects', 'id', ['delete' => 'RESTRICT'])
            ->addIndex(['course_id', 'sort_order'])
            ->create();
    }

    /**
     * @param string $name Table name
     * @return \Migrations\Db\Table
     */
    protected function stamped(string $name): \Migrations\Db\Table
    {
        return $this->table($name)
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('modified_by', 'uuid', ['null' => true, 'default' => null]);
    }
}
