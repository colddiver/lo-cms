<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The review of courseware: an author asks for a revision of a document to be reviewed, a peer
 * (another instructor of its units) or a publisher approves it or asks for changes, and they
 * comment. A document's approved revision is the revision of its latest approved review; an
 * official manual prints it.
 */
class Reviews extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('reviews')
            ->addColumn('source', 'string', ['limit' => 100])
            ->addColumn('foreign_key', 'integer')
            ->addColumn('revision_number', 'integer')
            ->addColumn('status', 'string', ['limit' => 20])
            ->addColumn('requested_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('reviewer_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('decided_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('decided', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['source', 'foreign_key', 'status'])
            ->addIndex(['status'])
            ->create();

        $this->table('review_comments')
            ->addColumn('review_id', 'integer')
            ->addColumn('user_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('revision_number', 'integer', ['null' => true, 'default' => null])
            ->addColumn('kind', 'string', ['limit' => 20, 'default' => 'comment'])
            ->addColumn('body', 'text', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['review_id', 'id'])
            ->addForeignKey('review_id', 'reviews', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
