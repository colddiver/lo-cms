<?php
declare(strict_types=1);

namespace App\Service\Assistant;

use App\I18n\Locales;
use App\Model\Entity\AiProposal;
use App\Model\Entity\AiProposalItem;
use App\Model\Entity\Document;
use App\Model\Table\CompetenciesTable;
use App\Model\Table\DocumentsTable;
use App\Policy\AccessPolicy;
use App\Service\Search\CoursewareSearch;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;

/**
 * The assistant's proposals (App\Model\Table\AiProposalsTable): what the drafting tools create,
 * and what a person's decision on each item does.
 *
 * Two kinds of item:
 * - **create** a learning object for a sub-competency: its title and texts;
 * - **update** the texts (title and Markdown sections) of a courseware document, in its reference
 *   language; the fields as they were are kept (`base`), and an accept is refused when the record
 *   has changed since, so nobody's work is overwritten unseen.
 *
 * Every check a form makes is made again when an item is accepted: who may write it, its edit
 * lock, the table's rules. An accepted or edited item becomes an ordinary revision marked with the
 * item's AI run.
 */
class Proposals
{
    use LocatorAwareTrait;

    public const CREATE = 'create';
    public const UPDATE = 'update';

    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const EDITED = 'edited';
    public const DISCARDED = 'discarded';

    public const OPEN = 'open';
    public const CLOSED = 'closed';

    public const MAX_ITEMS = 20;

    /**
     * Fields a new learning object is proposed with.
     */
    public const OBJECT_FIELDS = ['title', 'reference_information', 'instructor_information', 'workbook_information'];

    /**
     * @param \App\Policy\AccessPolicy $policy Access rules
     * @param array<string, mixed>|null $user The person
     */
    public function __construct(private readonly AccessPolicy $policy, private readonly ?array $user)
    {
    }

    /**
     * Status names in the current locale.
     *
     * @return array<string, string>
     */
    public static function statusNames(): array
    {
        return [
            self::PENDING => __('To review'),
            self::ACCEPTED => __('Accepted'),
            self::EDITED => __('Edited and saved'),
            self::DISCARDED => __('Discarded'),
        ];
    }

    /**
     * Names of the text fields of courseware, in the current locale (as the forms label them).
     *
     * @return array<string, string>
     */
    public static function fieldLabels(): array
    {
        return [
            'title' => __('Title'),
            'reference_information' => __('Reference information'),
            'instructor_information' => __('Instructor information'),
            'workbook_information' => __('Learner workbook information'),
            'aim' => __('Aim'),
            'content' => __('Content'),
            'description' => __('Description'),
            'maintenance' => __('Maintaining the competencies'),
            'introduction' => __('Introduction'),
            'summary' => __('Summary'),
            'course_standards' => __('Course standards'),
            'training_standards' => __('Course training standards'),
            'schedule' => __('Schedule'),
            'learner_copy' => __('Learner copy'),
            'answer_sheet' => __('Answer sheet'),
            'answer_key' => __('Answer key'),
            'marking_guide' => __('Marking guide'),
        ];
    }

    /**
     * Whether the person may be offered the drafting tools.
     *
     * @return bool
     */
    public function mayPropose(): bool
    {
        return $this->policy->canCreateCourseware($this->user);
    }

    /**
     * New learning objects, one per item.
     *
     * @param string $title Proposal title
     * @param list<mixed> $items Items: competency_id, title, texts, note
     * @param string $locale Language the texts are written in
     * @param int|null $conversationId Conversation
     * @param int|null $runId AI run
     * @return array<string, mixed> What the tool returns
     * @throws \App\Service\Assistant\ToolError
     */
    public function proposeLearningObjects(string $title, array $items, string $locale, ?int $conversationId, ?int $runId): array
    {
        if (!$this->mayPropose()) {
            throw new ToolError('This person may not write courseware: they cannot be proposed new learning objects.');
        }
        $this->checkCount($items);
        /** @var \App\Model\Table\CompetenciesTable $competencies */
        $competencies = $this->fetchTable('Competencies');
        $rows = [];
        $existing = [];
        foreach ($items as $i => $item) {
            $n = $i + 1;
            if (!is_array($item)) {
                throw new ToolError("Item {$n} is not an object.");
            }
            $id = (int)($item['competency_id'] ?? 0);
            $node = $competencies->find()->where([
                'Competencies.id' => $id,
                'Competencies.level' => CompetenciesTable::SUB,
                'Competencies.active' => true,
            ])->first();
            if ($node === null) {
                throw new ToolError("Item {$n}: competency {$id} is not an active sub-competency. A learning object is built around one.");
            }
            $payload = ['competency_id' => $id];
            foreach (self::OBJECT_FIELDS as $field) {
                $value = trim((string)($item[$field] ?? ''));
                if ($value !== '') {
                    $payload[$field] = $value;
                }
            }
            if (empty($payload['title']) || mb_strlen($payload['title']) > 255) {
                throw new ToolError("Item {$n}: a title of 1 to 255 characters is required.");
            }
            $payload['reference_locale'] = $locale;
            $count = $this->fetchTable('LearningObjects')->find()
                ->where(['LearningObjects.competency_id' => $id, 'LearningObjects.active' => true])
                ->count();
            if ($count > 0) {
                $existing[] = "item {$n} (competency {$id} already has {$count})";
            }
            $rows[] = [
                'record_source' => 'LearningObjects',
                'action' => self::CREATE,
                'payload' => $payload,
                'note' => trim((string)($item['note'] ?? '')) ?: null,
            ];
        }
        $proposal = $this->store($title, $rows, $conversationId, $runId);

        return $this->summary($proposal, count($rows)) + ($existing ? ['note' => 'Existing learning objects: ' . implode(', ', $existing)] : []);
    }

    /**
     * Changes to the texts of documents, one per item.
     *
     * @param string $title Proposal title
     * @param list<mixed> $items Items: type, id, fields, note
     * @param int|null $conversationId Conversation
     * @param int|null $runId AI run
     * @param callable(string): bool $maySend Whether a record type may be sent to the assistant
     * @return array<string, mixed> What the tool returns
     * @throws \App\Service\Assistant\ToolError
     */
    public function proposeChanges(string $title, array $items, ?int $conversationId, ?int $runId, callable $maySend): array
    {
        $this->checkCount($items);
        $rows = [];
        foreach ($items as $i => $item) {
            $n = $i + 1;
            if (!is_array($item)) {
                throw new ToolError("Item {$n} is not an object.");
            }
            $type = (string)($item['type'] ?? '');
            if (!isset(CoursewareSearch::TYPES[$type])) {
                throw new ToolError("Item {$n}: unknown document type {$type}.");
            }
            if (!$maySend($type)) {
                throw new ToolError("Item {$n}: administrators do not allow {$type} to be sent to the assistant.");
            }
            $table = $this->documents($type);
            $document = $table->find('forEditing')->contain(['Units'])->where([$table->aliasField('id') => (int)($item['id'] ?? 0)])->first();
            if (!$document instanceof Document || !$this->policy->canEditCourseware($this->user, $document->unitIds())) {
                throw new ToolError("Item {$n}: no such document, or this person may not edit it.");
            }
            $fields = $item['fields'] ?? null;
            if (!is_array($fields) || $fields === []) {
                throw new ToolError("Item {$n}: give the fields to change.");
            }
            $unknown = array_diff(array_keys($fields), $table->translatedFields());
            if ($unknown) {
                throw new ToolError(sprintf(
                    'Item %d: %s has no text field %s. Fields: %s.',
                    $n,
                    $type,
                    implode(', ', $unknown),
                    implode(', ', $table->translatedFields()),
                ));
            }
            $payload = [];
            $base = [];
            foreach ($fields as $field => $value) {
                $value = trim((string)$value);
                $current = (string)$document->get($field);
                if ($value === trim($current)) {
                    continue;
                }
                if ($field === 'title' && ($value === '' || mb_strlen($value) > 255)) {
                    throw new ToolError("Item {$n}: a title of 1 to 255 characters is required.");
                }
                $payload[$field] = $value;
                $base[$field] = $document->get($field);
            }
            if ($payload === []) {
                throw new ToolError("Item {$n}: the fields given are the same as the document's.");
            }
            $rows[] = [
                'record_source' => $type,
                'record_id' => (int)$document->id,
                'action' => self::UPDATE,
                'payload' => $payload,
                'base' => $base,
                'note' => trim((string)($item['note'] ?? '')) ?: null,
            ];
        }
        $proposal = $this->store($title, $rows, $conversationId, $runId);

        return $this->summary($proposal, count($rows));
    }

    /**
     * Accept an item as it is.
     *
     * @param \App\Model\Entity\AiProposalItem $item Pending item of the person's
     * @param int|null $unitId Unit of a new document, when the person has several
     * @return int The record's id
     * @throws \App\Service\Assistant\ProposalError
     */
    public function accept(AiProposalItem $item, ?int $unitId = null): int
    {
        $this->requirePending($item);
        $table = $this->documents($item->record_source);
        $payload = $item->payloadData();
        $options = [
            'associated' => ['Units'],
            'revisionComment' => __('Proposed by the assistant'),
            'aiRunId' => $item->ai_run_id,
        ];
        if ($item->action === self::CREATE) {
            if (!$this->policy->canCreateCourseware($this->user)) {
                throw new ProposalError(__('Only instructors of a unit can write courseware.'));
            }
            $units = $this->unitsFor($unitId);
            $locale = (string)($payload['reference_locale'] ?? '');
            $data = ['reference_locale' => Locales::isActive($locale) ? $locale : Locales::default(), 'units' => ['_ids' => $units]]
                + array_intersect_key($payload, array_flip(array_merge(self::OBJECT_FIELDS, ['competency_id'])));
            $document = $table->newEntity($data, ['associated' => ['Units'], 'accessibleFields' => ['*' => true]]);
        } else {
            $document = $table->find('forEditing')->contain(['Units'])->where([$table->aliasField('id') => (int)$item->record_id])->first();
            if (!$document instanceof Document) {
                throw new ProposalError(__('The document no longer exists.'));
            }
            if (!$this->policy->canEditCourseware($this->user, $document->unitIds())) {
                throw new ProposalError(__('You may not edit this document.'));
            }
            /** @var \App\Model\Table\EditLocksTable $locks */
            $locks = $this->fetchTable('EditLocks');
            if (!$locks->canSave($item->record_source, (int)$item->record_id, $this->userId())) {
                throw new ProposalError(__('Someone is editing this document. Try again when they are done, or edit the proposal.'));
            }
            if ($this->changedSince($item, $document)) {
                throw new ProposalError(__('The document has changed since this was proposed. Edit the proposal to see both.'));
            }
            $document = $table->patchEntity($document, array_intersect_key($payload, array_flip($table->translatedFields())), [
                'fields' => $table->translatedFields(),
            ]);
        }
        if ($document->getErrors() || !$table->save($document, $options)) {
            $errors = array_map(fn(array $messages) => implode(' ', $messages), $document->getErrors());
            throw new ProposalError(__('It could not be saved: {0}', implode(' ', $errors) ?: __('check it in the form.')));
        }
        $this->decide($item, self::ACCEPTED, (int)$document->id);

        return (int)$document->id;
    }

    /**
     * @param \App\Model\Entity\AiProposalItem $item Pending item of the person's
     * @return void
     */
    public function discard(AiProposalItem $item): void
    {
        $this->requirePending($item);
        $this->decide($item, self::DISCARDED, null);
    }

    /**
     * The item was edited in the record's form and saved.
     *
     * @param \App\Model\Entity\AiProposalItem $item Pending item of the person's
     * @param int $recordId Record saved
     * @return void
     */
    public function edited(AiProposalItem $item, int $recordId): void
    {
        $this->requirePending($item);
        $this->decide($item, self::EDITED, $recordId);
    }

    /**
     * Whether the proposed fields of a change are no longer what they were when it was proposed.
     *
     * @param \App\Model\Entity\AiProposalItem $item Item
     * @param \App\Model\Entity\Document $document Document read for editing
     * @return bool
     */
    public function changedSince(AiProposalItem $item, Document $document): bool
    {
        foreach ($item->baseData() as $field => $value) {
            if (trim((string)$document->get($field)) !== trim((string)$value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A pending item of the person's, or null.
     *
     * @param int $id Item id
     * @return \App\Model\Entity\AiProposalItem|null
     */
    public function pendingItem(int $id): ?AiProposalItem
    {
        $item = $this->fetchTable('AiProposalItems')->find()
            ->contain(['AiProposals'])
            ->where(['AiProposalItems.id' => $id, 'AiProposalItems.status' => self::PENDING, 'AiProposals.user_id' => $this->userId()])
            ->first();

        return $item instanceof AiProposalItem ? $item : null;
    }

    /**
     * Units a new document gets: the one chosen, or the person's only unit.
     *
     * @param int|null $unitId Unit chosen
     * @return list<int>
     * @throws \App\Service\Assistant\ProposalError
     */
    private function unitsFor(?int $unitId): array
    {
        $assignable = $this->policy->assignableUnits($this->user);
        if ($unitId === null && $assignable !== null && count($assignable) === 1) {
            return $assignable;
        }
        if ($unitId === null || ($assignable !== null && !in_array($unitId, $assignable, true)) || !$this->fetchTable('Units')->exists(['id' => $unitId])) {
            throw new ProposalError(__('Choose the unit it belongs to.'));
        }

        return [$unitId];
    }

    /**
     * @param \App\Model\Entity\AiProposalItem $item Item
     * @param string $status Decision
     * @param int|null $recordId Record produced
     * @return void
     */
    private function decide(AiProposalItem $item, string $status, ?int $recordId): void
    {
        $items = $this->fetchTable('AiProposalItems');
        $item->status = $status;
        $item->result_id = $recordId;
        $item->decided_by = $this->userId();
        $item->decided = new DateTime();
        $items->saveOrFail($item);
        if (!$items->exists(['ai_proposal_id' => $item->ai_proposal_id, 'status' => self::PENDING])) {
            $proposals = $this->fetchTable('AiProposals');
            $proposals->updateAll(['status' => self::CLOSED, 'modified' => new DateTime()], ['id' => $item->ai_proposal_id]);
        }
    }

    /**
     * @param \App\Model\Entity\AiProposalItem $item Item
     * @return void
     * @throws \App\Service\Assistant\ProposalError
     */
    private function requirePending(AiProposalItem $item): void
    {
        if ($item->status !== self::PENDING) {
            throw new ProposalError(__('This item has already been decided.'));
        }
    }

    /**
     * @param string $title Title
     * @param list<array<string, mixed>> $rows Items
     * @param int|null $conversationId Conversation
     * @param int|null $runId AI run
     * @return \App\Model\Entity\AiProposal
     */
    private function store(string $title, array $rows, ?int $conversationId, ?int $runId): AiProposal
    {
        $title = trim($title);
        if ($title === '') {
            throw new ToolError('Give the proposal a title.');
        }
        $items = [];
        foreach ($rows as $i => $row) {
            $items[] = [
                'payload' => (string)json_encode($row['payload'], JSON_UNESCAPED_UNICODE),
                'base' => isset($row['base']) ? (string)json_encode($row['base'], JSON_UNESCAPED_UNICODE) : null,
                'status' => self::PENDING,
                'ai_run_id' => $runId,
                'sort_order' => $i,
            ] + $row;
        }
        $proposals = $this->fetchTable('AiProposals');
        $proposal = $proposals->newEntity([
            'user_id' => $this->userId(),
            'ai_conversation_id' => $conversationId,
            'title' => mb_substr($title, 0, 255),
            'status' => self::OPEN,
            'ai_proposal_items' => $items,
        ], ['associated' => ['AiProposalItems' => ['accessibleFields' => ['*' => true]]], 'accessibleFields' => ['*' => true]]);
        $proposals->saveOrFail($proposal, ['associated' => ['AiProposalItems']]);
        assert($proposal instanceof AiProposal);

        return $proposal;
    }

    /**
     * @param \App\Model\Entity\AiProposal $proposal Proposal
     * @param int $count Items
     * @return array<string, mixed>
     */
    private function summary(AiProposal $proposal, int $count): array
    {
        return [
            'proposal_id' => $proposal->id,
            'items' => $count,
            'review_url' => Router::url(['prefix' => false, 'plugin' => false, 'controller' => 'Proposals', 'action' => 'view', $proposal->id]),
            'next' => 'Nothing is saved yet. Tell the person to review the proposal (link to review_url): they accept, edit or discard each item.',
        ];
    }

    /**
     * @param list<mixed> $items Items
     * @return void
     */
    private function checkCount(array $items): void
    {
        if ($items === []) {
            throw new ToolError('Give at least one item.');
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new ToolError('At most ' . self::MAX_ITEMS . ' items per proposal: split it.');
        }
    }

    /**
     * @param string $type Table alias
     * @return \App\Model\Table\DocumentsTable
     */
    private function documents(string $type): DocumentsTable
    {
        $table = $this->fetchTable($type);
        assert($table instanceof DocumentsTable);

        return $table;
    }

    /**
     * @return string
     */
    private function userId(): string
    {
        return (string)($this->user['id'] ?? '');
    }
}
