<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Phase 5: publications. A generated PDF of a course (Instructor Manual, Reference Manual or Learner
 * Workbook), a draft or an official release in one language, kept with its bill of material: the
 * documents that went into it and the revision of each.
 */
class Publications extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('publications')
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('modified_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('course_id', 'integer')
            ->addColumn('type', 'string', ['limit' => 20])
            ->addColumn('release', 'string', ['limit' => 20])
            ->addColumn('locale', 'string', ['limit' => 10])
            ->addColumn('stored_name', 'string', ['limit' => 64])
            ->addColumn('size', 'integer', ['default' => 0])
            ->addColumn('pages', 'integer', ['default' => 0])
            ->addColumn('warnings', 'text', ['null' => true, 'default' => null])
            ->addForeignKey('course_id', 'courses', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['course_id', 'created'])
            ->addIndex(['stored_name'], ['unique' => true])
            ->create();

        $this->table('publication_items')
            ->addColumn('publication_id', 'integer')
            ->addColumn('source', 'string', ['limit' => 100])
            ->addColumn('foreign_key', 'integer')
            ->addColumn('revision', 'integer', ['null' => true, 'default' => null])
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addForeignKey('publication_id', 'publications', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['source', 'foreign_key'])
            ->create();
    }
}
