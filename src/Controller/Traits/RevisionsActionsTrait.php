<?php
declare(strict_types=1);

namespace App\Controller\Traits;

use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;

/**
 * History of a versioned record: list its revisions, compare two, restore one. The controller
 * names its table in `$revisionsTable` and provides `loadForRevisions()` (which also checks the
 * user may read the record), `revisionTitle()` and `mayRestore()`.
 */
trait RevisionsActionsTrait
{
    /**
     * @param string $id Record id
     * @return void
     */
    public function revisions(string $id): void
    {
        $table = $this->fetchTable($this->revisionsTable);
        $record = $this->loadForRevisions($id);
        /** @var \App\Model\Behavior\RevisionsBehavior $behavior */
        $behavior = $table->getBehavior('Revisions');
        $revisions = $behavior->findRevisions($id)->contain(['Authors' => ['fields' => ['id', 'username']]])->all();
        $this->set(compact('record', 'revisions'));
        $this->set('recordTitle', $this->revisionTitle($record));
        $this->set('canRestore', $this->mayRestore($record));
        $this->viewBuilder()->setTemplatePath('Revisions')->setTemplate('index');
    }

    /**
     * @param string $id Record id
     * @return void
     */
    public function compare(string $id): void
    {
        $table = $this->fetchTable($this->revisionsTable);
        $record = $this->loadForRevisions($id);
        /** @var \App\Model\Behavior\RevisionsBehavior $behavior */
        $behavior = $table->getBehavior('Revisions');
        $latest = (int)($behavior->findRevisions($id)->first()?->get('number') ?? 1);
        $from = (int)$this->request->getQuery('from', max(1, $latest - 1));
        $to = (int)$this->request->getQuery('to', $latest);
        $this->set('changes', $behavior->compareRevisions($id, min($from, $to), max($from, $to)));
        $this->set(compact('record', 'from', 'to', 'latest'));
        $this->set('recordTitle', $this->revisionTitle($record));
        $this->viewBuilder()->setTemplatePath('Revisions')->setTemplate('compare');
    }

    /**
     * @param string $id Record id
     * @param string $number Revision number
     * @return \Cake\Http\Response|null
     */
    public function restore(string $id, string $number): ?Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Behavior\RevisionsBehavior $behavior */
        $behavior = $this->fetchTable($this->revisionsTable)->getBehavior('Revisions');
        if (!$this->mayRestore($this->loadForRevisions($id))) {
            throw new ForbiddenException();
        }
        $behavior->restoreRevision($id, (int)$number);
        $this->Flash->success(__('Revision {0} restored, as a new revision.', $number));

        return $this->redirect(['action' => 'view', $id]);
    }
}
