<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The assistant's conversations, kept so one can be resumed and audited: each user turn, each
 * answer, each tool call with what it returned (cut to a length), and each limit reached. Tokens
 * are summed on the conversation, for its limit.
 */
class Assistant extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('ai_conversations')
            ->addColumn('user_id', 'uuid')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('input_tokens', 'integer', ['default' => 0])
            ->addColumn('output_tokens', 'integer', ['default' => 0])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['user_id', 'modified'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->table('ai_messages')
            ->addColumn('ai_conversation_id', 'integer')
            ->addColumn('role', 'string', ['limit' => 16])
            ->addColumn('content', 'text', ['null' => true, 'default' => null])
            ->addColumn('page', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('tool_name', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('tool_input', 'text', ['null' => true, 'default' => null])
            ->addColumn('ai_run_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['ai_conversation_id', 'id'])
            ->addForeignKey('ai_conversation_id', 'ai_conversations', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
