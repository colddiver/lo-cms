<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\AiProposal;
use App\Model\Entity\AiProposalItem;
use App\Model\Entity\Document;
use App\Model\Table\DocumentsTable;
use App\Service\Assistant\ProposalError;
use App\Service\Assistant\Proposals;
use App\Service\Competencies\CompetencyPicker;
use App\Service\Search\CoursewareSearch;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * The assistant's proposals, each person's own: the list, and the review of one, item by item
 * (accept, edit in the record's own form, discard). Reviewing needs no AI connection: a proposal
 * made while the assistant was on can be decided after it is turned off.
 */
class ProposalsController extends AppController
{
    /**
     * The person's proposals: open ones first.
     *
     * @return void
     */
    public function index(): void
    {
        $proposals = $this->fetchTable('AiProposals')->find()
            ->where(['AiProposals.user_id' => $this->userId()])
            ->contain(['AiProposalItems' => fn($q) => $q->select(['id', 'ai_proposal_id', 'status'])])
            ->orderByDesc('AiProposals.id')
            ->all()
            ->toList();
        usort($proposals, fn($a, $b) => ($a->get('status') === Proposals::OPEN ? 0 : 1) <=> ($b->get('status') === Proposals::OPEN ? 0 : 1));
        $this->set('proposals', $proposals);
        $this->set('statusNames', Proposals::statusNames());
    }

    /**
     * One proposal, item by item.
     *
     * @param string $id Proposal id
     * @return void
     */
    public function view(string $id): void
    {
        $proposal = $this->own($id);
        $items = [];
        $competencyIds = [];
        foreach ($proposal->ai_proposal_items as $item) {
            $payload = $item->payloadData();
            $entry = ['item' => $item, 'payload' => $payload, 'document' => null, 'changed' => false, 'current' => []];
            if ($item->action === Proposals::UPDATE) {
                $table = $this->fetchTable($item->record_source);
                assert($table instanceof DocumentsTable);
                $document = $table->find('forEditing')->contain(['Units'])->where([$table->aliasField('id') => (int)$item->record_id])->first();
                if ($document instanceof Document) {
                    $entry['document'] = $document;
                    $entry['changed'] = $item->status === Proposals::PENDING && $this->proposals()->changedSince($item, $document);
                    foreach (array_keys($payload) as $field) {
                        $entry['current'][$field] = (string)$document->get($field);
                    }
                }
            } else {
                $competencyIds[] = (int)($payload['competency_id'] ?? 0);
            }
            $items[] = $entry;
        }
        $paths = [];
        if ($competencyIds) {
            /** @var array<int, \App\Model\Entity\Competency> $all */
            $all = $this->fetchTable('Competencies')->find('ordered', retired: true)->all()->indexBy('id')->toArray();
            $all = CompetencyPicker::paths($all);
            $paths = array_intersect_key($all, array_flip($competencyIds));
            $nodes = $this->fetchTable('Competencies')->find()
                ->contain(['Verbs'])
                ->where(['Competencies.id IN' => $competencyIds])
                ->all()->indexBy('id')->toArray();
            $this->set('competencies', $nodes);
        }
        $assignable = $this->policy()->assignableUnits($this->userData());
        $units = $this->fetchTable('Units')->find('list')->orderByAsc('Units.sort_order');
        if ($assignable !== null) {
            $units->where(['Units.id IN' => $assignable ?: [0]]);
        }
        $this->set(compact('proposal', 'items', 'paths'));
        $this->set('unitOptions', $units->toArray());
        $this->set('typeNames', CoursewareSearch::typeNames());
        $this->set('controllers', CoursewareSearch::TYPES);
        $this->set('fieldLabels', Proposals::fieldLabels());
        $this->set('statusNames', Proposals::statusNames());
    }

    /**
     * Accept an item as it is.
     *
     * @param string $id Item id
     * @return \Cake\Http\Response|null
     */
    public function accept(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $item = $this->pending($id);
        $unit = (int)$this->request->getData('unit_id');
        try {
            $this->proposals()->accept($item, $unit > 0 ? $unit : null);
            $this->Flash->success(__('Accepted and saved.'));
        } catch (ProposalError $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect(['action' => 'view', $item->ai_proposal_id, '#' => 'item-' . $item->id]);
    }

    /**
     * Discard an item.
     *
     * @param string $id Item id
     * @return \Cake\Http\Response|null
     */
    public function discard(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $item = $this->pending($id);
        try {
            $this->proposals()->discard($item);
            $this->Flash->success(__('Discarded.'));
        } catch (ProposalError $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect(['action' => 'view', $item->ai_proposal_id, '#' => 'item-' . $item->id]);
    }

    /**
     * Discard every item still to review.
     *
     * @param string $id Proposal id
     * @return \Cake\Http\Response|null
     */
    public function discardRest(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $proposal = $this->own($id);
        $count = 0;
        foreach ($proposal->ai_proposal_items as $item) {
            if ($item->status === Proposals::PENDING) {
                $this->proposals()->discard($item);
                $count++;
            }
        }
        $this->Flash->success(__n('{0} item discarded.', '{0} items discarded.', $count, $count));

        return $this->redirect(['action' => 'view', $proposal->id]);
    }

    /**
     * Edit an item in the record's own form: the form opens with what was proposed.
     *
     * @param string $id Item id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $item = $this->pending($id);
        if ($item->status !== Proposals::PENDING) {
            $this->Flash->error(__('This item has already been decided.'));

            return $this->redirect(['action' => 'view', $item->ai_proposal_id]);
        }
        $controller = CoursewareSearch::TYPES[$item->record_source] ?? throw new NotFoundException();
        $url = $item->action === Proposals::CREATE
            ? ['controller' => $controller, 'action' => 'add']
            : ['controller' => $controller, 'action' => 'edit', $item->record_id];

        return $this->redirect($url + ['prefix' => false, 'plugin' => false, '?' => ['proposal_item' => $item->id]]);
    }

    /**
     * @param string $id Proposal id
     * @return \App\Model\Entity\AiProposal
     */
    private function own(string $id): AiProposal
    {
        $proposal = $this->fetchTable('AiProposals')->find()
            ->contain(['AiProposalItems' => ['Deciders']])
            ->where(['AiProposals.id' => (int)$id, 'AiProposals.user_id' => $this->userId()])
            ->first();
        if (!$proposal instanceof AiProposal) {
            throw new NotFoundException();
        }

        return $proposal;
    }

    /**
     * @param string $id Item id
     * @return \App\Model\Entity\AiProposalItem
     */
    private function pending(string $id): AiProposalItem
    {
        $item = $this->fetchTable('AiProposalItems')->find()
            ->contain(['AiProposals'])
            ->where(['AiProposalItems.id' => (int)$id, 'AiProposals.user_id' => $this->userId()])
            ->first();
        if (!$item instanceof AiProposalItem) {
            throw new NotFoundException();
        }

        return $item;
    }

    /**
     * @return \App\Service\Assistant\Proposals
     */
    private function proposals(): Proposals
    {
        return new Proposals($this->policy(), $this->userData());
    }

    /**
     * @return string
     */
    private function userId(): string
    {
        return (string)($this->userData()['id'] ?? '');
    }
}
