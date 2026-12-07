<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Ai\AiUnavailableException;
use App\Controller\Traits\RevisionsActionsTrait;
use App\I18n\Locales;
use App\Model\Behavior\TranslationStatusBehavior;
use App\Model\Entity\CurriculumItem;
use App\Model\Entity\Document;
use App\Model\Table\AttachmentsTable;
use App\Model\Table\DocumentsTable;
use App\Policy\AccessPolicy;
use App\Service\Assistant\Proposals;
use App\Service\Courseware\TranslationAssistant;
use App\Service\Reviews\Reviews;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\RulesChecker;

/**
 * Courseware documents: references, learning objects, learning activities and exams share their
 * screens. Everyone who may read lists and opens references and learning objects; learning
 * activities, exams, instructor information and learner workbook information are for instructors
 * of the document's units. Instructors write the documents of their units.
 *
 * A save publishes a new version; "Save draft" keeps the proposed version as a draft revision and
 * leaves the published one as it is. Translations carry a status (current, outdated, needs review).
 */
abstract class DocumentsController extends AppController
{
    use RevisionsActionsTrait {
        restore as protected restoreRevisionAction;
    }

    protected DocumentsTable $Documents;

    protected string $revisionsTable;

    /**
     * Name of one document, in the current locale.
     *
     * @return string
     */
    abstract protected function singular(): string;

    /**
     * Name of the list, in the current locale.
     *
     * @return string
     */
    abstract protected function plural(): string;

    /**
     * Help topic slug for these pages.
     *
     * @return string
     */
    abstract public static function helpSlug(): string;

    /**
     * The Markdown sections, in reading order: field => [label, audience ('all' or 'instructor'),
     * help text]. Every field is a translated field of the table.
     *
     * @return array<string, array{0: string, 1: string, 2?: string}>
     */
    abstract protected function sections(): array;

    /**
     * Fields a form may set besides the title, the sections, the reference language, the units and
     * the translations (links included).
     *
     * @return list<string>
     */
    protected function extraFields(): array
    {
        return [];
    }

    /**
     * Associations saved with the document, besides its units.
     *
     * @return list<string>
     */
    protected function associated(): array
    {
        return [];
    }

    /**
     * Associations loaded to show a document.
     *
     * @return array<string|int, mixed>
     */
    protected function viewContain(): array
    {
        return [];
    }

    /**
     * Associations loaded for the list.
     *
     * @return array<string|int, mixed>
     */
    protected function listContain(): array
    {
        return [];
    }

    /**
     * Data for the type's own part of the page.
     *
     * @param \App\Model\Entity\Document $document Document
     * @param bool $instructor Whether the reader sees instructor content
     * @return void
     */
    protected function viewData(Document $document, bool $instructor): void
    {
    }

    /**
     * Options for the type's own part of the form.
     *
     * @param \App\Model\Entity\Document $document Document
     * @return void
     */
    protected function formData(Document $document): void
    {
    }

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \App\Model\Table\DocumentsTable $table */
        $table = $this->fetchTable($this->revisionsTable);
        $this->Documents = $table;
    }

    /**
     * Element prefix of the type's own parts (templates/element/documents/<type>_*.php).
     *
     * @return string
     */
    protected function type(): string
    {
        return strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $this->revisionsTable));
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $user = $this->userData();
        $open = in_array($this->revisionsTable, AccessPolicy::OPEN_DOCUMENTS, true);
        $units = $open ? null : $this->policy()->readableUnits($user);
        $unit = (int)$this->request->getQuery('unit');
        if ($unit > 0) {
            $units = $units === null ? [$unit] : array_values(array_intersect($units, [$unit]));
        }
        $retired = (bool)$this->request->getQuery('retired');
        $search = trim((string)$this->request->getQuery('q'));
        $query = $this->Documents->find('listing', retired: $retired, units: $units, search: $search)->contain($this->listContain());
        $this->set('documents', $this->paginate($query, ['limit' => 50, 'maxLimit' => 100]));
        $this->set('unitOptions', $this->fetchTable('Units')->find('list')->orderByAsc('Units.sort_order')->toArray());
        $this->set('restricted', !$open && $this->policy()->readableUnits($user) === []);
        $this->set('canCreate', $this->policy()->canCreateCourseware($user));
        $this->set(compact('retired', 'search', 'unit'));
        $this->setCommon();
        $this->render('/Documents/index');
    }

    /**
     * @param string $id Document id
     * @return void
     */
    public function view(string $id): void
    {
        $document = $this->Documents->get($id, contain: array_merge(['Units'], $this->viewContain()));
        $user = $this->userData();
        if (!$this->policy()->canReadDocument($user, $this->revisionsTable, $document->unitIds())) {
            throw new ForbiddenException();
        }
        $instructor = $this->policy()->canReadInstructorContent($user, $document->unitIds());
        $canEdit = $this->policy()->canEditCourseware($user, $document->unitIds());
        $this->set('document', $document);
        $this->set('instructor', $instructor);
        $this->set('canEdit', $canEdit);
        $this->set('inUse', $this->Documents->inUse($document));
        $this->set('attachments', $this->attachments()->forDocument($this->revisionsTable, (int)$id)->all()->toList());
        $this->set('signedIn', $user !== null);
        if ($user !== null) {
            $this->set('revisionCount', $this->Documents->revisions()->findRevisions($id)->count());
        }
        if ($canEdit) {
            $this->set('statuses', $this->Documents->translationStatus()->statuses($id));
            $this->set('draft', $this->Documents->revisions()->latestDraft($id));
        }
        if ($instructor && Reviews::isReviewed($this->revisionsTable)) {
            $reviews = new Reviews($this->policy(), $user);
            $this->set('reviewState', $reviews->state($this->revisionsTable, (int)$id));
            if ($canEdit) {
                $this->set('reviewers', $reviews->eligibleReviewers($this->revisionsTable, (int)$id));
            }
        }
        $this->set('usedInCourses', $this->coursesUsing((int)$id));
        $this->set('usedInCurricula', $this->curriculaUsing((int)$id));
        $this->viewData($document, $instructor);
        $this->setCommon();
        $this->render('/Documents/view');
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $user = $this->userData();
        if (!$this->policy()->canCreateCourseware($user)) {
            throw new ForbiddenException(__('Only instructors of a unit can write courseware.'));
        }
        $document = $this->Documents->newEmptyEntity();
        $mine = $this->policy()->assignableUnits($user);
        if ($mine !== null && count($mine) === 1) {
            $document->set('units', $this->fetchTable('Units')->find()->where(['Units.id' => $mine[0]])->all()->toList());
            $document->setDirty('units', false);
        }
        if ($this->request->is('post')) {
            $document = $this->patch($document, []);
            if (!$document->getErrors() && $this->Documents->save($document, $this->saveOptions())) {
                $this->proposalEdited((int)$document->id);
                $this->Flash->success(__('{0} saved.', $this->singular()));

                return $this->redirect(['action' => 'view', $document->id]);
            }
            $this->Flash->error(__('{0} could not be saved. Check the form.', $this->singular()));
        } else {
            $document = $this->withProposal($document, Proposals::CREATE);
        }

        return $this->renderForm($document);
    }

    /**
     * Edit, under a lock. `?draft=<number>` opens a draft revision in the form.
     *
     * @param string $id Document id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $document = $this->loadForEdit($id);
        $user = $this->userData();
        $original = $document->unitIds();
        if (!$this->policy()->canEditCourseware($user, $original)) {
            throw new ForbiddenException();
        }
        /** @var \App\Model\Table\EditLocksTable $locks */
        $locks = $this->fetchTable('EditLocks');
        $userId = (string)$this->request->getAttribute('identity')->getIdentifier();
        $held = $locks->acquire($this->revisionsTable, $id, $userId);
        $draftNumber = (int)$this->request->getQuery('draft');

        if ($this->request->is(['post', 'put', 'patch'])) {
            if ($held !== null) {
                $this->Flash->error(__('{0} is editing this record. Your changes were not saved.', $held->get('user')?->get('username') ?? __('Someone')));
            } else {
                $document = $this->patch($document, $original);
                if ($this->request->getData('save_draft') && !$document->getErrors() && $this->Documents->checkRules($document, RulesChecker::UPDATE)) {
                    $this->Documents->revisions()->saveDraft($document, (string)$this->request->getData('revision_comment') ?: null, [
                        'ai_run_id' => $this->aiRunId(),
                    ]);
                    $locks->release($this->revisionsTable, $id, $userId);
                    $this->Flash->success(__('Draft saved. The published version is unchanged.'));

                    return $this->redirect(['action' => 'view', $id]);
                }
                if (!$this->request->getData('save_draft') && !$document->getErrors() && $this->Documents->save($document, $this->saveOptions())) {
                    $this->confirmReviewed((int)$id);
                    $this->proposalEdited((int)$id);
                    $locks->release($this->revisionsTable, $id, $userId);
                    $this->Flash->success(__('{0} saved.', $this->singular()));

                    return $this->redirect(['action' => 'view', $id]);
                }
                $this->Flash->error(__('{0} could not be saved. Check the form.', $this->singular()));
            }
        } elseif ($draftNumber > 0) {
            $revision = $this->Documents->revisions()->getRevision($id, $draftNumber);
            $data = $revision->data();
            $document = $this->Documents->patchEntity($document, $this->Documents->revisions()->patchData($data) + [
                '_translations' => array_map(
                    fn($row) => array_intersect_key((array)$row, array_flip($this->Documents->translatedFields())),
                    (array)($data['_translations'] ?? []),
                ),
            ], ['associated' => array_merge(['Units'], $this->associated()), 'accessibleFields' => ['*' => true]]);
            $this->set('openedDraft', $revision);
        } else {
            $document = $this->withProposal($document, Proposals::UPDATE);
        }
        $this->set('lockHeldBy', $held?->get('user')?->get('username'));
        $this->set('draft', $draftNumber > 0 ? null : $this->Documents->revisions()->latestDraft($id));

        return $this->renderForm($document);
    }

    /**
     * Retire a document or bring it back.
     *
     * @param string $id Document id
     * @return \Cake\Http\Response|null
     */
    public function retire(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $document = $this->Documents->get($id, contain: ['Units']);
        $this->requireEdit($document);
        $document->set('active', !$document->active);
        $this->Documents->saveOrFail($document, ['revisionComment' => $document->active ? __('Brought back') : __('Retired')]);
        $this->Flash->success($document->active ? __('{0} is back in use.', $this->singular()) : __('{0} is retired.', $this->singular()));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * Delete a document nothing uses. Its history is kept.
     *
     * @param string $id Document id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $document = $this->Documents->get($id, contain: ['Units']);
        $this->requireEdit($document);
        if ($this->Documents->delete($document)) {
            $this->Flash->success(__('{0} deleted.', $this->singular()));

            return $this->redirect(['action' => 'index']);
        }
        $this->Flash->error(__('This document is used; retire it instead.'));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * @param string $id Document id
     * @param string $number Revision number
     * @return \Cake\Http\Response|null
     */
    public function restore(string $id, string $number): ?Response
    {
        return $this->restoreRevisionAction($id, $number);
    }

    /**
     * AI: translate the reference text as it stands in the form into another language (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string|null $id Document id (none while creating)
     * @return \Cake\Http\Response
     */
    public function translate(AiClient $client, ?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        [$locale, $reference, $from] = $this->aiInput($id);
        try {
            $result = (new TranslationAssistant($client))->translate($this->Documents, $reference, $locale, $id === null ? null : (int)$id, $from);
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }

        return $this->json($result);
    }

    /**
     * AI: carry the changes made to the reference since a translation was made into that
     * translation, keeping its own wording elsewhere (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string $id Document id
     * @return \Cake\Http\Response
     */
    public function sync(AiClient $client, string $id): Response
    {
        $this->request->allowMethod(['post']);
        [$locale, $reference, $referenceLocale] = $this->aiInput($id);
        $from = $this->Documents->translationStatus()->statuses($id)[$locale]['from'] ?? null;
        $translation = array_intersect_key((array)$this->request->getData('translation'), array_flip($this->Documents->translatedFields()));
        $assistant = new TranslationAssistant($client);
        try {
            if ($from === null || array_filter($translation) === []) {
                return $this->json($assistant->translate($this->Documents, $reference, $locale, (int)$id, $referenceLocale));
            }
            $before = $this->Documents->revisions()->getRevision($id, $from)->data();

            return $this->json($assistant->sync($this->Documents, $before, $reference, $translation, $locale, (int)$id, $referenceLocale));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * Courses whose outline or exams use this document ("Referenced by").
     *
     * @param int $id Document id
     * @return list<\App\Model\Entity\Document>
     */
    protected function coursesUsing(int $id): array
    {
        $field = [
            'LearningActivities' => 'learning_activity_id',
            'LearningObjects' => 'learning_object_id',
            'Exams' => 'exam_id',
        ][$this->revisionsTable] ?? null;
        if ($field === null) {
            return [];
        }
        /** @var \App\Model\Table\CoursesTable $courses */
        $courses = $this->fetchTable('Courses');
        $ids = $courses->idsUsing($field, $id);

        return $ids ? $courses->find()->where(['Courses.id IN' => $ids])->orderByAsc('Courses.code')->all()->toList() : [];
    }

    /**
     * Curricula whose outline uses this document ("Referenced by").
     *
     * @param int $id Document id
     * @return list<\App\Model\Entity\Curriculum>
     */
    protected function curriculaUsing(int $id): array
    {
        $type = [
            'Courses' => CurriculumItem::COURSE,
            'ExternalTrainings' => CurriculumItem::EXTERNAL,
            'StaffingProcesses' => CurriculumItem::STAFFING,
        ][$this->revisionsTable] ?? null;
        if ($type === null) {
            return [];
        }
        /** @var \App\Model\Table\CurriculaTable $curricula */
        $curricula = $this->fetchTable('Curricula');

        return $curricula->using($type, $id);
    }

    /**
     * @param string|null $id Document id
     * @return array{0: string, 1: array<string, string>, 2: string} Target locale, the reference text, its locale
     */
    protected function aiInput(?string $id): array
    {
        if ($id === null) {
            if (!$this->policy()->canCreateCourseware($this->userData())) {
                throw new ForbiddenException();
            }
        } else {
            $this->requireEdit($this->Documents->get($id, contain: ['Units']));
        }
        $locale = (string)$this->request->getData('locale');
        if (!Locales::isActive($locale)) {
            throw new ForbiddenException(__('This language is not active.'));
        }
        $reference = [];
        foreach ($this->Documents->translatedFields() as $field) {
            $reference[$field] = (string)$this->request->getData('reference.' . $field);
        }
        $from = (string)$this->request->getData('reference_locale');

        return [$locale, $reference, Locales::isActive($from) ? $from : Locales::default()];
    }

    /**
     * @param \App\Model\Entity\Document $document Document with its units
     * @return void
     */
    protected function requireEdit(Document $document): void
    {
        if (!$this->policy()->canEditCourseware($this->userData(), $document->unitIds())) {
            throw new ForbiddenException();
        }
    }

    /**
     * @param string $id Document id
     * @return \App\Model\Entity\Document
     */
    protected function loadForEdit(string $id): Document
    {
        return $this->Documents->find('forEditing')
            ->contain(['Units'] + array_fill_keys($this->associated(), []))
            ->where([$this->Documents->aliasField('id') => $id])
            ->firstOrFail();
    }

    /**
     * Patch from the form. Units outside those the user may assign are refused, except the ones
     * the document already had; an instructor keeps at least one of their own units on it.
     *
     * @param \App\Model\Entity\Document $document Document
     * @param list<int> $original Units it had
     * @return \App\Model\Entity\Document
     */
    protected function patch(Document $document, array $original): Document
    {
        $data = (array)$this->request->getData();
        $data['units'] = ['_ids' => array_values(array_unique(array_map('intval', array_filter((array)($data['units']['_ids'] ?? [])))))];
        // Every link is posted, even when emptied: a missing list means "none".
        foreach ($this->associated() as $association) {
            $property = $this->Documents->getAssociation($association)->getProperty();
            if ($this->Documents->getAssociation($association) instanceof BelongsToMany) {
                $ids = is_array($data[$property] ?? null) ? (array)($data[$property]['_ids'] ?? []) : [];
                $data[$property] = ['_ids' => array_values(array_unique(array_filter(array_map('intval', $ids))))];
            } elseif (!is_array($data[$property] ?? null)) {
                $data[$property] = [];
            }
        }
        $fields = array_merge(
            ['title', 'reference_locale', '_translations', 'units'],
            array_keys($this->sections()),
            $this->extraFields(),
        );
        $document = $this->Documents->patchEntity($document, $data, [
            'fields' => $fields,
            'associated' => array_merge(['Units'], $this->associated()),
        ]);
        $assignable = $this->policy()->assignableUnits($this->userData());
        if ($assignable !== null) {
            $chosen = $data['units']['_ids'];
            if (array_diff($chosen, $assignable, $original)) {
                $document->setError('units', __('You can only choose units you are an instructor of.'));
            } elseif ($chosen && !array_intersect($chosen, $assignable)) {
                $document->setError('units', __('Keep at least one of your units, or you could no longer edit it.'));
            }
        }

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    protected function saveOptions(): array
    {
        return [
            'associated' => array_merge(['Units'], $this->associated()),
            'revisionComment' => $this->request->getData('revision_comment'),
            'minorChange' => (bool)$this->request->getData('minor_change'),
            'translationReview' => array_keys(array_filter((array)$this->request->getData('translation_review'))),
            'aiRunId' => $this->aiRunId(),
        ];
    }

    /**
     * `?proposal_item=<id>`: the form opens with what the assistant proposed for this record (a
     * pending item of the person's own, of this type and record), and says so.
     *
     * @param \App\Model\Entity\Document $document Document (new, or read for editing)
     * @param string $action create or update
     * @return \App\Model\Entity\Document
     */
    protected function withProposal(Document $document, string $action): Document
    {
        $id = (int)$this->request->getQuery('proposal_item');
        $proposals = new Proposals($this->policy(), $this->userData());
        $item = $id > 0 ? $proposals->pendingItem($id) : null;
        if (
            $item === null || $item->record_source !== $this->Documents->getAlias() || $item->action !== $action
            || ($action === Proposals::UPDATE && $item->record_id !== (int)$document->id)
        ) {
            return $document;
        }
        $this->set('proposalChanged', $action === Proposals::UPDATE && $proposals->changedSince($item, $document));
        $this->set('proposalItem', $item);
        $fields = array_merge($this->Documents->translatedFields(), $this->extraFields(), ['reference_locale']);

        return $this->Documents->patchEntity($document, array_intersect_key($item->payloadData(), array_flip($fields)), [
            'fields' => $fields,
            'validate' => false,
        ]);
    }

    /**
     * After a save from a proposal's form, the item is marked edited.
     *
     * @param int $recordId Record saved
     * @return void
     */
    protected function proposalEdited(int $recordId): void
    {
        $id = (int)$this->request->getData('proposal_item');
        $proposals = new Proposals($this->policy(), $this->userData());
        $item = $id > 0 ? $proposals->pendingItem($id) : null;
        if ($item !== null && $item->record_source === $this->Documents->getAlias()) {
            $proposals->edited($item, $recordId);
        }
    }

    /**
     * Translations the author marked as reviewed without changing them: no longer "needs review".
     * (A save that changes nothing writes nothing, so the behaviour cannot see these.)
     *
     * @param int $id Document id
     * @return void
     */
    protected function confirmReviewed(int $id): void
    {
        $reviewed = array_keys(array_filter((array)$this->request->getData('translation_review'), fn($v) => $v === '0'));
        if ($reviewed) {
            $this->Documents->translationStatus()->confirmReviewed($id, array_map('strval', $reviewed));
        }
    }

    /**
     * The AI run the form's content came from, when a suggestion was used.
     *
     * @return int|null
     */
    protected function aiRunId(): ?int
    {
        $id = (int)$this->request->getData('ai_run_id');

        return $id > 0 ? $id : null;
    }

    /**
     * @param \App\Model\Entity\Document $document Document
     * @return \Cake\Http\Response|null
     */
    protected function renderForm(Document $document): ?Response
    {
        // A form from a proposal that did not save keeps its proposal.
        $posted = (int)$this->request->getData('proposal_item');
        if ($posted > 0 && !$this->viewBuilder()->hasVar('proposalItem')) {
            $this->set('proposalItem', (new Proposals($this->policy(), $this->userData()))->pendingItem($posted));
        }
        $assignable = $this->policy()->assignableUnits($this->userData());
        $units = $this->fetchTable('Units')->find('list')->orderByAsc('Units.sort_order');
        if ($assignable !== null) {
            $units->where(['Units.id IN' => array_merge($assignable, $document->unitIds()) ?: [0]]);
        }
        $this->set('document', $document);
        $this->set('unitOptions', $units->toArray());
        $this->set('locales', Locales::active());
        $this->set('aiTranslation', (new TranslationAssistant(AiClient::fromSettings()))->isEnabled($this->revisionsTable));
        if (!$document->isNew()) {
            $statuses = $this->Documents->translationStatus()->statuses($document->id);
            $this->set('statuses', $statuses);
            $this->set('changes', $this->referenceChanges($document, $statuses));
            $this->set('attachments', $this->attachments()->forDocument($this->revisionsTable, $document->id)->all()->toList());
        }
        $this->formData($document);
        $this->setCommon();
        $this->render('/Documents/form');

        return null;
    }

    /**
     * For each outdated translation, the reference text it was made from, field by field.
     *
     * @param \App\Model\Entity\Document $document Document
     * @param array<string, array{status: string, from: int|null}> $statuses Statuses
     * @return array<string, array<string, string>> locale => field => reference text then
     */
    protected function referenceChanges(Document $document, array $statuses): array
    {
        $out = [];
        foreach ($statuses as $locale => $status) {
            if ($status['status'] !== TranslationStatusBehavior::OUTDATED || $status['from'] === null) {
                continue;
            }
            try {
                $data = $this->Documents->revisions()->getRevision($document->id, $status['from'])->data();
            } catch (RecordNotFoundException) {
                continue;
            }
            foreach ($this->Documents->translatedFields() as $field) {
                $out[$locale][$field] = (string)($data[$field] ?? '');
            }
        }

        return $out;
    }

    /**
     * @return void
     */
    protected function setCommon(): void
    {
        $this->set('source', $this->revisionsTable);
        $this->set('type', $this->type());
        $this->set('singular', $this->singular());
        $this->set('plural', $this->plural());
        $this->set('helpSlug', static::helpSlug());
        $this->set('sections', $this->sections());
        $this->set('translatedFields', $this->Documents->translatedFields());
    }

    /**
     * @param \Cake\Datasource\EntityInterface $record Record
     * @return string
     */
    protected function revisionTitle(EntityInterface $record): string
    {
        return (string)$record->get('title');
    }

    /**
     * @param string $id Document id
     * @return \Cake\Datasource\EntityInterface
     */
    protected function loadForRevisions(string $id): EntityInterface
    {
        $document = $this->Documents->get($id, contain: ['Units']);
        $user = $this->userData();
        // A revision holds every field: instructor sections are in it.
        $restricted = in_array('instructor', array_column($this->sections(), 1), true);
        if (
            !$this->policy()->canReadDocument($user, $this->revisionsTable, $document->unitIds())
            || ($restricted && !$this->policy()->canReadInstructorContent($user, $document->unitIds()))
        ) {
            throw new ForbiddenException();
        }

        return $document;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $record Record
     * @return bool
     */
    protected function mayRestore(EntityInterface $record): bool
    {
        return $record instanceof Document && $this->policy()->canEditCourseware($this->userData(), $record->unitIds());
    }

    /**
     * @return \App\Model\Table\AttachmentsTable
     */
    protected function attachments(): AttachmentsTable
    {
        /** @var \App\Model\Table\AttachmentsTable */
        return $this->fetchTable('Attachments');
    }

    /**
     * @param array<string, mixed> $data Data
     * @param int $status HTTP status
     * @return \Cake\Http\Response
     */
    protected function json(array $data, int $status = 200): Response
    {
        return $this->response->withStatus($status)->withType('application/json')
            ->withStringBody((string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
