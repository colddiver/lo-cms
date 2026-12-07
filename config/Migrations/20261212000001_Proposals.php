<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The assistant's proposals: sets of new or changed records a person reviews item by item.
 *
 * An item holds the record type, the record (none for a new one), the action, the fields proposed
 * (`payload`, JSON) and, for a change, the fields as they were when it was proposed (`base`), so
 * an accept is refused when the record has changed since. Its decision (accepted, edited or
 * discarded), by whom and when, and the record it produced are kept.
 */
class Proposals extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('ai_proposals')
            ->addColumn('user_id', 'uuid')
            ->addColumn('ai_conversation_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('status', 'string', ['limit' => 16, 'default' => 'open'])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['user_id', 'status'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('ai_conversation_id', 'ai_conversations', 'id', ['delete' => 'SET_NULL'])
            ->create();

        $this->table('ai_proposal_items')
            ->addColumn('ai_proposal_id', 'integer')
            ->addColumn('record_source', 'string', ['limit' => 100])
            ->addColumn('record_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('action', 'string', ['limit' => 16])
            ->addColumn('payload', 'text')
            ->addColumn('base', 'text', ['null' => true, 'default' => null])
            ->addColumn('note', 'text', ['null' => true, 'default' => null])
            ->addColumn('status', 'string', ['limit' => 16, 'default' => 'pending'])
            ->addColumn('ai_run_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('result_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('decided_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('decided', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addIndex(['ai_proposal_id', 'sort_order'])
            ->addForeignKey('ai_proposal_id', 'ai_proposals', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
