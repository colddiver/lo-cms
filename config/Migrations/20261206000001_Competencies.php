<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Phase 2: the competency hierarchy and competency tables.
 */
class Competencies extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        // One tree for the organization (Tree behaviour: parent_id, lft, rght).
        $this->stamped('competencies')
            ->addColumn('parent_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('lft', 'integer', ['null' => true, 'default' => null])
            ->addColumn('rght', 'integer', ['null' => true, 'default' => null])
            ->addColumn('level', 'string', ['limit' => 16])
            ->addColumn('key', 'string', ['limit' => 100])
            ->addColumn('label', 'string', ['limit' => 500, 'null' => true, 'default' => null])
            ->addColumn('verb_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('body', 'text', ['null' => true, 'default' => null])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addIndex(['key'], ['unique' => true])
            ->addIndex(['parent_id'])
            ->addIndex(['lft', 'rght'])
            ->addForeignKey('parent_id', 'competencies', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('verb_id', 'verbs', 'id', ['delete' => 'RESTRICT'])
            ->create();
        $this->translations('competencies', ['label' => ['string', 500], 'body' => ['text', null]]);

        $this->stamped('competency_tables')
            ->addColumn('key', 'string', ['limit' => 100])
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('job', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('owner', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('description', 'text', ['null' => true, 'default' => null])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addIndex(['key'], ['unique' => true])
            ->create();
        $this->translations('competency_tables', [
            'title' => ['string', 255],
            'job' => ['string', 255],
            'description' => ['text', null],
        ]);

        $this->stamped('competency_table_items')
            ->addColumn('competency_table_id', 'integer')
            ->addColumn('competency_id', 'integer')
            ->addColumn('performance_environment_id', 'integer')
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addIndex(['competency_table_id', 'sort_order'])
            ->addIndex(['competency_id'])
            ->addForeignKey('competency_table_id', 'competency_tables', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('competency_id', 'competencies', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('performance_environment_id', 'performance_environments', 'id', ['delete' => 'RESTRICT'])
            ->create();
    }

    /**
     * @param string $name Table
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
        $table->addForeignKey('id', $name, 'id', ['delete' => 'CASCADE'])->create();
    }
}
