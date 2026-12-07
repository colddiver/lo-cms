<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Phase 3: courseware. References, learning objects, learning activities and exams, each owned by
 * one or more units and translated with a status per language; attachments; the glossary.
 *
 * `references` is an SQL keyword, so references live in `reference_documents`.
 */
class Courseware extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->document('reference_documents')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('content', 'text', ['null' => true, 'default' => null])
            ->addColumn('competency_id', 'integer', ['null' => true, 'default' => null])
            ->addForeignKey('competency_id', 'competencies', 'id', ['delete' => 'SET_NULL'])
            ->create();
        $this->translations('reference_documents', ['title' => ['string', 255], 'content' => ['text', null]]);
        $this->units('reference_documents', 'reference_document_units', 'reference_document_id');

        $this->document('learning_objects')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('competency_id', 'integer')
            ->addColumn('reference_information', 'text', ['null' => true, 'default' => null])
            ->addColumn('instructor_information', 'text', ['null' => true, 'default' => null])
            ->addColumn('workbook_information', 'text', ['null' => true, 'default' => null])
            ->addForeignKey('competency_id', 'competencies', 'id', ['delete' => 'RESTRICT'])
            ->create();
        $this->translations('learning_objects', [
            'title' => ['string', 255],
            'reference_information' => ['text', null],
            'instructor_information' => ['text', null],
            'workbook_information' => ['text', null],
        ]);
        $this->units('learning_objects', 'learning_object_units', 'learning_object_id');
        $this->stamped('learning_object_references')
            ->addColumn('learning_object_id', 'integer')
            ->addColumn('reference_document_id', 'integer')
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addForeignKey('learning_object_id', 'learning_objects', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('reference_document_id', 'reference_documents', 'id', ['delete' => 'RESTRICT'])
            ->create();

        $this->document('learning_activities')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('performance_environment_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('delivery_minutes', 'integer', ['null' => true, 'default' => null])
            ->addColumn('aim', 'text', ['null' => true, 'default' => null])
            ->addColumn('instructor_information', 'text', ['null' => true, 'default' => null])
            ->addColumn('workbook_information', 'text', ['null' => true, 'default' => null])
            ->addForeignKey('performance_environment_id', 'performance_environments', 'id', ['delete' => 'RESTRICT'])
            ->create();
        $this->translations('learning_activities', [
            'title' => ['string', 255],
            'aim' => ['text', null],
            'instructor_information' => ['text', null],
            'workbook_information' => ['text', null],
        ]);
        $this->units('learning_activities', 'learning_activity_units', 'learning_activity_id');
        foreach (['learning_activity_strategies', 'learning_activity_resources'] as $name) {
            $this->table($name)
                ->addColumn('learning_activity_id', 'integer')
                ->addColumn('lookup_id', 'integer')
                ->addForeignKey('learning_activity_id', 'learning_activities', 'id', ['delete' => 'CASCADE'])
                ->addForeignKey('lookup_id', 'lookups', 'id', ['delete' => 'RESTRICT'])
                ->addIndex(['learning_activity_id', 'lookup_id'], ['unique' => true])
                ->create();
        }
        $this->stamped('learning_activity_objects')
            ->addColumn('learning_activity_id', 'integer')
            ->addColumn('learning_object_id', 'integer')
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addForeignKey('learning_activity_id', 'learning_activities', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('learning_object_id', 'learning_objects', 'id', ['delete' => 'RESTRICT'])
            ->create();

        $this->document('exams')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('learner_copy', 'text', ['null' => true, 'default' => null])
            ->addColumn('answer_sheet', 'text', ['null' => true, 'default' => null])
            ->addColumn('answer_key', 'text', ['null' => true, 'default' => null])
            ->addColumn('marking_guide', 'text', ['null' => true, 'default' => null])
            ->create();
        $this->translations('exams', [
            'title' => ['string', 255],
            'learner_copy' => ['text', null],
            'answer_sheet' => ['text', null],
            'answer_key' => ['text', null],
            'marking_guide' => ['text', null],
        ]);
        $this->units('exams', 'exam_units', 'exam_id');
        $this->table('exam_competencies')
            ->addColumn('exam_id', 'integer')
            ->addColumn('competency_id', 'integer')
            ->addForeignKey('exam_id', 'exams', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('competency_id', 'competencies', 'id', ['delete' => 'RESTRICT'])
            ->addIndex(['exam_id', 'competency_id'], ['unique' => true])
            ->create();

        $this->stamped('attachments')
            ->addColumn('source', 'string', ['limit' => 100])
            ->addColumn('foreign_key', 'integer')
            ->addColumn('filename', 'string', ['limit' => 255])
            ->addColumn('stored_name', 'string', ['limit' => 64])
            ->addColumn('media_type', 'string', ['limit' => 127])
            ->addColumn('size', 'integer')
            ->addColumn('description', 'string', ['limit' => 500, 'null' => true, 'default' => null])
            ->addIndex(['source', 'foreign_key'])
            ->addIndex(['source', 'foreign_key', 'filename'], ['unique' => true])
            ->addIndex(['stored_name'], ['unique' => true])
            ->create();

        $this->stamped('glossary_terms')
            ->addColumn('key', 'string', ['limit' => 100])
            ->addColumn('term', 'string', ['limit' => 255])
            ->addColumn('notes', 'text', ['null' => true, 'default' => null])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addIndex(['key'], ['unique' => true])
            ->create();
        $this->table('glossary_terms_translations', ['id' => false, 'primary_key' => ['id', 'locale']])
            ->addColumn('id', 'integer')
            ->addColumn('locale', 'string', ['limit' => 10])
            ->addColumn('term', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addForeignKey('id', 'glossary_terms', 'id', ['delete' => 'CASCADE'])
            ->create();
    }

    /**
     * A versioned document: footprint, reference language, retired flag.
     *
     * @param string $name Table name
     * @return \Migrations\Db\Table
     */
    protected function document(string $name): \Migrations\Db\Table
    {
        return $this->stamped($name)
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('active', 'boolean', ['default' => true]);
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

    /**
     * Shadow translation table with a status per language: `translation_status` (current,
     * outdated, review) and `translated_from` (the reference revision the translation follows).
     *
     * @param string $name Base table
     * @param array<string, array{0: string, 1: int|null}> $fields Translated fields
     * @return void
     */
    protected function translations(string $name, array $fields): void
    {
        $table = $this->table($name . '_translations', ['id' => false, 'primary_key' => ['id', 'locale']])
            ->addColumn('id', 'integer')
            ->addColumn('locale', 'string', ['limit' => 10]);
        foreach ($fields as $field => [$type, $limit]) {
            $options = ['null' => true, 'default' => null];
            if ($limit !== null) {
                $options['limit'] = $limit;
            }
            $table->addColumn($field, $type, $options);
        }
        $table->addColumn('translation_status', 'string', ['limit' => 16, 'default' => 'current'])
            ->addColumn('translated_from', 'integer', ['null' => true, 'default' => null])
            ->addForeignKey('id', $name, 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
