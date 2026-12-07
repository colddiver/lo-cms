<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Phase 1: organization, locales, taxonomy, lookups, and the frameworks
 * (audit log, revisions, edit locks, settings, AI run log).
 *
 * Every table carries id, created, modified, created_by, modified_by.
 * User ids are UUIDs (CakeDC/Users).
 */
class Phase1Skeleton extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('users')
            ->addColumn('locale', 'string', ['limit' => 10, 'null' => true, 'default' => null])
            ->addColumn('timezone', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->update();

        $this->stamped('languages')
            ->addColumn('locale', 'string', ['limit' => 10])
            ->addColumn('name', 'string', ['limit' => 100])
            ->addColumn('is_default', 'boolean', ['default' => false])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addIndex(['locale'], ['unique' => true])
            ->create();

        $this->stamped('units')
            ->addColumn('key', 'string', ['limit' => 64])
            ->addColumn('name', 'string', ['limit' => 255])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addIndex(['key'], ['unique' => true])
            ->create();
        $this->translations('units', ['name' => ['string', 255]]);

        $this->stamped('unit_memberships')
            ->addColumn('user_id', 'uuid')
            ->addColumn('unit_id', 'integer')
            ->addColumn('role', 'string', ['limit' => 32, 'default' => 'instructor'])
            ->addIndex(['user_id', 'unit_id'], ['unique' => true])
            ->addIndex(['unit_id'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('unit_id', 'units', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->stamped('verb_domains')
            ->addColumn('key', 'string', ['limit' => 32])
            ->addColumn('name', 'string', ['limit' => 100])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addIndex(['key'], ['unique' => true])
            ->create();
        $this->translations('verb_domains', ['name' => ['string', 100]]);

        $this->stamped('verbs')
            ->addColumn('verb_domain_id', 'integer')
            ->addColumn('key', 'string', ['limit' => 64])
            ->addColumn('name', 'string', ['limit' => 100])
            ->addColumn('definition', 'text', ['null' => true, 'default' => null])
            ->addColumn('rank', 'integer', ['null' => true, 'default' => null])
            ->addColumn('complexity', 'string', ['limit' => 10, 'null' => true, 'default' => null])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addIndex(['key'], ['unique' => true])
            ->addIndex(['verb_domain_id'])
            ->addForeignKey('verb_domain_id', 'verb_domains', 'id')
            ->create();
        $this->translations('verbs', ['name' => ['string', 100], 'definition' => ['text', null]]);

        $this->stamped('performance_environments')
            ->addColumn('code', 'string', ['limit' => 8])
            ->addColumn('name', 'string', ['limit' => 100])
            ->addColumn('definition', 'text', ['null' => true, 'default' => null])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addIndex(['code'], ['unique' => true])
            ->create();
        $this->translations('performance_environments', ['name' => ['string', 100], 'definition' => ['text', null]]);

        $this->stamped('lookups')
            ->addColumn('type', 'string', ['limit' => 32])
            ->addColumn('parent_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('key', 'string', ['limit' => 64])
            ->addColumn('name', 'string', ['limit' => 255])
            ->addColumn('reference_locale', 'string', ['limit' => 10, 'default' => 'en_CA'])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addIndex(['type', 'key'], ['unique' => true])
            ->addIndex(['parent_id'])
            ->create();
        $this->translations('lookups', ['name' => ['string', 255]]);

        $this->stamped('audit_logs')
            ->addColumn('user_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('source', 'string', ['limit' => 100])
            ->addColumn('foreign_key', 'string', ['limit' => 64])
            ->addColumn('action', 'string', ['limit' => 16])
            ->addColumn('changes', 'text', ['null' => true, 'default' => null])
            ->addIndex(['source', 'foreign_key'])
            ->addIndex(['user_id'])
            ->addIndex(['created'])
            ->create();

        $this->stamped('revisions')
            ->addColumn('source', 'string', ['limit' => 100])
            ->addColumn('foreign_key', 'string', ['limit' => 64])
            ->addColumn('number', 'integer')
            ->addColumn('status', 'string', ['limit' => 16, 'default' => 'published'])
            ->addColumn('comment', 'string', ['limit' => 500, 'null' => true, 'default' => null])
            ->addColumn('snapshot', 'text', ['limit' => 4294967295])
            ->addColumn('restored_from', 'integer', ['null' => true, 'default' => null])
            ->addColumn('ai_run_id', 'integer', ['null' => true, 'default' => null])
            ->addIndex(['source', 'foreign_key', 'number'], ['unique' => true])
            ->create();

        $this->stamped('edit_locks')
            ->addColumn('source', 'string', ['limit' => 100])
            ->addColumn('foreign_key', 'string', ['limit' => 64])
            ->addColumn('user_id', 'uuid')
            ->addColumn('expires', 'datetime')
            ->addIndex(['source', 'foreign_key'], ['unique' => true])
            ->create();

        $this->stamped('settings')
            ->addColumn('key', 'string', ['limit' => 100])
            ->addColumn('value', 'text', ['null' => true, 'default' => null])
            ->addIndex(['key'], ['unique' => true])
            ->create();

        $this->stamped('ai_runs')
            ->addColumn('task', 'string', ['limit' => 64])
            ->addColumn('category', 'string', ['limit' => 32])
            ->addColumn('connection', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('provider', 'string', ['limit' => 32, 'null' => true, 'default' => null])
            ->addColumn('model', 'string', ['limit' => 128, 'null' => true, 'default' => null])
            ->addColumn('user_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('record_source', 'string', ['limit' => 100, 'null' => true, 'default' => null])
            ->addColumn('record_id', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('input_tokens', 'integer', ['null' => true, 'default' => null])
            ->addColumn('output_tokens', 'integer', ['null' => true, 'default' => null])
            ->addColumn('latency_ms', 'integer', ['null' => true, 'default' => null])
            ->addColumn('outcome', 'string', ['limit' => 16])
            ->addColumn('error', 'text', ['null' => true, 'default' => null])
            ->addIndex(['category', 'created'])
            ->addIndex(['user_id'])
            ->create();
    }

    /**
     * A table with the standard footprint columns.
     *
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
     * Shadow translation table for CakePHP's Translate behaviour (ShadowTable strategy).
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
        $table->addForeignKey('id', $name, 'id', ['delete' => 'CASCADE'])->create();
    }
}
