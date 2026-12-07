<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Curricula, and the two ways besides a course that a competency is acquired: external training
 * (given by a provider) and staffing processes (the competencies a new hire brings).
 *
 * External training and staffing processes are courseware documents (units, translations,
 * revisions) listing the competencies they give, each at a performance environment.
 *
 * A curriculum leads to a competency table. Its outline is a flat list in reading order like a
 * course's: 0 a group, 1 a staffing process, external training or course in the group. A group's
 * title is written in the reference language, the other languages in `title_translations`.
 */
class Curricula extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->document('external_trainings')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('provider', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('description', 'text', ['null' => true, 'default' => null])
            ->create();
        $this->translations('external_trainings', ['description']);
        $this->units('external_trainings', 'external_training_units', 'external_training_id');
        $this->competencies('external_training_competencies', 'external_training_id', 'external_trainings');

        $this->document('staffing_processes')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('description', 'text', ['null' => true, 'default' => null])
            ->create();
        $this->translations('staffing_processes', ['description']);
        $this->units('staffing_processes', 'staffing_process_units', 'staffing_process_id');
        $this->competencies('staffing_process_competencies', 'staffing_process_id', 'staffing_processes');

        $this->document('curricula')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('competency_table_id', 'integer')
            ->addColumn('description', 'text', ['null' => true, 'default' => null])
            ->addColumn('maintenance', 'text', ['null' => true, 'default' => null])
            ->addForeignKey('competency_table_id', 'competency_tables', 'id', ['delete' => 'RESTRICT'])
            ->create();
        $this->translations('curricula', ['description', 'maintenance']);
        $this->units('curricula', 'curriculum_units', 'curriculum_id');

        $this->stamped('curriculum_items')
            ->addColumn('curriculum_id', 'integer')
            ->addColumn('depth', 'integer', ['default' => 0])
            ->addColumn('type', 'string', ['limit' => 20])
            ->addColumn('staffing_process_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('external_training_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('course_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('title_translations', 'text', ['null' => true, 'default' => null])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addForeignKey('curriculum_id', 'curricula', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('staffing_process_id', 'staffing_processes', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('external_training_id', 'external_trainings', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('course_id', 'courses', 'id', ['delete' => 'RESTRICT'])
            ->addIndex(['curriculum_id', 'sort_order'])
            ->create();
    }

    /**
     * A courseware document's common columns.
     *
     * @param string $name Table
     * @return \Migrations\Db\Table
     */
    protected function document(string $name): \Migrations\Db\Table
    {
        return $this->stamped($name)
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('active', 'boolean', ['default' => true]);
    }

    /**
     * Shadow translation table: the title and these text fields, with a status per language.
     *
     * @param string $name Base table
     * @param list<string> $texts Translated text fields besides the title
     * @return void
     */
    protected function translations(string $name, array $texts): void
    {
        $table = $this->table($name . '_translations', ['id' => false, 'primary_key' => ['id', 'locale']])
            ->addColumn('id', 'integer')
            ->addColumn('locale', 'string', ['limit' => 10])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => true, 'default' => null]);
        foreach ($texts as $field) {
            $table->addColumn($field, 'text', ['null' => true, 'default' => null]);
        }
        $table->addColumn('translation_status', 'string', ['limit' => 16, 'default' => 'current'])
            ->addColumn('translated_from', 'integer', ['null' => true, 'default' => null])
            ->addForeignKey('id', $name, 'id', ['delete' => 'CASCADE'])
            ->create();
    }

    /**
     * The units that own a document.
     *
     * @param string $name Document table
     * @param string $join Join table
     * @param string $foreignKey Its key in the join table
     * @return void
     */
    protected function units(string $name, string $join, string $foreignKey): void
    {
        $this->table($join)
            ->addColumn($foreignKey, 'integer')
            ->addColumn('unit_id', 'integer')
            ->addForeignKey($foreignKey, $name, 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('unit_id', 'units', 'id', ['delete' => 'RESTRICT'])
            ->addIndex([$foreignKey, 'unit_id'], ['unique' => true])
            ->create();
    }

    /**
     * The competencies a document gives, in order, each at an environment.
     *
     * @param string $name Join table
     * @param string $foreignKey The document's key in it
     * @param string $documents Document table
     * @return void
     */
    protected function competencies(string $name, string $foreignKey, string $documents): void
    {
        $this->stamped($name)
            ->addColumn($foreignKey, 'integer')
            ->addColumn('competency_id', 'integer')
            ->addColumn('performance_environment_id', 'integer')
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addForeignKey($foreignKey, $documents, 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('competency_id', 'competencies', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('performance_environment_id', 'performance_environments', 'id', ['delete' => 'RESTRICT'])
            ->addIndex([$foreignKey, 'sort_order'])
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
