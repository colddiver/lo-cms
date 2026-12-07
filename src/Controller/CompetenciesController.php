<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Ai\AiUnavailableException;
use App\Controller\Traits\RevisionsActionsTrait;
use App\I18n\Locales;
use App\Model\Entity\Competency;
use App\Model\Table\CompetenciesTable;
use App\Policy\AccessPolicy;
use App\Service\Competencies\BranchDrafter;
use App\Service\Competencies\CompetencyAssistant;
use App\Service\Competencies\HierarchyImporter;
use App\Service\Help\HelpSearch;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\I18n;
use Locale;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The competency hierarchy: browse and search for everyone signed in; add, edit, move, retire and
 * restore revisions for competency managers.
 *
 * @property \App\Model\Table\CompetenciesTable $Competencies
 */
class CompetenciesController extends AppController
{
    use RevisionsActionsTrait;

    protected CompetenciesTable $Competencies;

    protected string $revisionsTable = 'Competencies';

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \App\Model\Table\CompetenciesTable $table */
        $table = $this->fetchTable('Competencies');
        $this->Competencies = $table;
    }

    /**
     * The tree, or with `?q=` the nodes whose text holds those words, each with its path.
     *
     * @return void
     */
    public function index(): void
    {
        $retired = (bool)$this->request->getQuery('retired');
        $query = trim((string)$this->request->getQuery('q', ''));
        $nodes = $this->Competencies->find('ordered', retired: $retired)->all()->toList();
        $this->set(compact('nodes', 'retired', 'query'));
        $this->set('depths', $this->depths($nodes));
        $this->set('matches', $query === '' ? null : $this->search($nodes, $query));
        $this->set('aiBranch', (new BranchDrafter(AiClient::fromSettings()))->isEnabled());
    }

    /**
     * @param string $id Node id
     * @return void
     */
    public function view(string $id): void
    {
        $competency = $this->Competencies->get($id, contain: ['Verbs' => ['VerbDomains'], 'ChildCompetencies' => ['Verbs']]);
        $this->set('competency', $competency);
        $this->set('path', $this->Competencies->ancestors((int)$id));
        $this->set('usedIn', $this->fetchTable('CompetencyTableItems')->find()
            ->contain(['CompetencyTables', 'PerformanceEnvironments'])
            ->where(['competency_id' => $id])
            ->orderByAsc('CompetencyTables.title')
            ->all());
        $this->set('learningObjects', $this->fetchTable('LearningObjects')->find('listing', retired: true)
            ->where(['LearningObjects.competency_id' => $id])->all()->toList());
        $this->set('references', $this->fetchTable('ReferenceDocuments')->find('listing', retired: true)
            ->where(['ReferenceDocuments.competency_id' => $id])->all()->toList());
        $this->set('inUse', $this->Competencies->inUse($competency));
        /** @var \App\Model\Behavior\RevisionsBehavior $revisions */
        $revisions = $this->Competencies->getBehavior('Revisions');
        $this->set('revisionCount', $revisions->findRevisions($id)->count());
    }

    /**
     * A new node under `?parent=`, or a competency area at the top.
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $parentId = $this->request->getQuery('parent') ?: $this->request->getData('parent_id');
        $parent = $parentId ? $this->Competencies->get($parentId) : null;
        $level = CompetenciesTable::childLevel($parent?->get('level'));
        if ($level === null) {
            throw new BadRequestException(__('A sub-competency cannot have competencies under it.'));
        }
        $competency = $this->Competencies->newEntity(['level' => $level, 'parent_id' => $parent?->get('id')], ['validate' => false]);
        if ($this->request->is('post')) {
            $data = ['level' => $level, 'parent_id' => $parent?->get('id')] + (array)$this->request->getData();
            $competency = $this->Competencies->patchEntity($competency, $data, ['fields' => $this->editable(true)]);
            $similar = [];
            if ($level === CompetenciesTable::SUB && !$this->request->getData('reuse_reviewed') && !$competency->getErrors()) {
                $similar = $this->Competencies->similar((string)$competency->get('body'));
            }
            if ($similar) {
                $this->set('similar', $similar);
                $this->Flash->warning(__('Similar sub-competencies already exist. Use one of them, or create this one anyway.'));
            } elseif ($this->Competencies->save($competency, ['revisionComment' => $this->request->getData('revision_comment')])) {
                $this->Flash->success(__('{0} saved.', CompetenciesTable::levelOptions()[$level]));

                return $this->redirect(['action' => 'view', $competency->get('id')]);
            } else {
                $this->Flash->error(__('{0} could not be saved. Check the form.', CompetenciesTable::levelOptions()[$level]));
            }
        }

        return $this->renderForm($competency, $parent);
    }

    /**
     * @param string $id Node id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        /** @var \App\Model\Entity\Competency $competency */
        $competency = $this->Competencies->find('forEditing')->where(['Competencies.id' => $id])->firstOrFail();
        /** @var \App\Model\Table\EditLocksTable $locks */
        $locks = $this->fetchTable('EditLocks');
        $userId = (string)$this->request->getAttribute('identity')->getIdentifier();
        $held = $locks->acquire('Competencies', $id, $userId);
        if ($this->request->is(['post', 'put', 'patch'])) {
            if ($held !== null) {
                $this->Flash->error(__('{0} is editing this record. Your changes were not saved.', $held->get('user')?->get('username') ?? __('Someone')));
            } else {
                $competency = $this->Competencies->patchEntity($competency, (array)$this->request->getData(), ['fields' => $this->editable(false)]);
                if ($this->Competencies->save($competency, ['revisionComment' => $this->request->getData('revision_comment')])) {
                    $locks->release('Competencies', $id, $userId);
                    $this->Flash->success(__('{0} saved.', CompetenciesTable::levelOptions()[$competency->level]));

                    return $this->redirect(['action' => 'view', $id]);
                }
                $this->Flash->error(__('{0} could not be saved. Check the form.', CompetenciesTable::levelOptions()[$competency->level]));
            }
        }
        $this->set('lockHeldBy', $held?->get('user')?->get('username'));
        $parent = $competency->parent_id ? $this->Competencies->get($competency->parent_id) : null;

        return $this->renderForm($competency, $parent);
    }

    /**
     * Move a node up or down among its siblings.
     *
     * @param string $id Node id
     * @param string $direction up or down
     * @return \Cake\Http\Response|null
     */
    public function move(string $id, string $direction): ?Response
    {
        $this->request->allowMethod(['post']);
        $node = $this->Competencies->get($id);
        $direction === 'up' ? $this->Competencies->tree()->moveUp($node) : $this->Competencies->tree()->moveDown($node);

        return $this->redirect($this->referer(['action' => 'index'], true));
    }

    /**
     * Retire a node (hidden from pickers, kept where used) or bring it back.
     *
     * @param string $id Node id
     * @return \Cake\Http\Response|null
     */
    public function retire(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $node = $this->Competencies->get($id);
        $node->set('active', !$node->get('active'));
        $this->Competencies->saveOrFail($node, ['revisionComment' => $node->get('active') ? __('Brought back') : __('Retired')]);
        $this->Flash->success($node->get('active') ? __('The competency is back in use.') : __('The competency is retired.'));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * Delete a node nothing uses; anything else is retired instead.
     *
     * @param string $id Node id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $node = $this->Competencies->get($id);
        if ($this->Competencies->inUse($node)) {
            $this->Flash->error(__('This competency is used; retire it instead.'));

            return $this->redirect(['action' => 'view', $id]);
        }
        $this->Competencies->deleteOrFail($node);
        $this->Flash->success(__('The competency was deleted.'));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Import a hierarchy from a JSON or CSV file: check it first, then import what was checked.
     *
     * @return \Cake\Http\Response|null
     */
    public function import(): ?Response
    {
        $session = $this->request->getSession();
        $plan = null;
        if ($this->request->is('post')) {
            $file = $this->request->getData('file');
            if ($this->request->getData('confirm') && $session->check('CompetencyImport')) {
                $pending = (array)$session->consume('CompetencyImport');
                $result = (new HierarchyImporter())->read((string)$pending['content'], (string)$pending['format'])
                    ->apply(__('Imported from {0}', (string)$pending['name']));
                if ($result['errors']) {
                    $plan = $result;
                } else {
                    $this->Flash->success(__(
                        'Import done: {0} added, {1} updated, {2} unchanged.',
                        $result['create'],
                        $result['update'],
                        $result['unchanged'],
                    ));

                    return $this->redirect(['action' => 'index']);
                }
            } elseif ($file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_OK) {
                $name = strtolower((string)$file->getClientFilename());
                $format = str_ends_with($name, '.csv') ? 'csv' : 'json';
                $content = (string)$file->getStream();
                $session->write('CompetencyImport', ['content' => $content, 'format' => $format, 'name' => $file->getClientFilename()]);
                $plan = (new HierarchyImporter())->read($content, $format)->plan();
            } else {
                $this->Flash->error(__('Choose a JSON or CSV file.'));
            }
        }
        $this->set('plan', $plan);
        $this->set('pending', $plan && !$plan['errors'] ? $session->read('CompetencyImport.name') : null);

        return null;
    }

    /**
     * Draft a branch of the hierarchy from material the organization owns, with AI: the material
     * and where the branch goes, then the draft to review, then the nodes kept are created.
     *
     * @param \App\Ai\AiClient $client Gateway
     * @return \Cake\Http\Response|null
     */
    public function draftBranch(AiClient $client): ?Response
    {
        $drafter = new BranchDrafter($client);
        if (!$drafter->isEnabled()) {
            throw new NotFoundException();
        }
        $locales = Locales::active();
        $data = (array)$this->request->getData();
        $parentId = (int)($data['parent_id'] ?? 0) ?: null;
        $locale = (string)($data['locale'] ?? I18n::getLocale());
        if (!isset($locales[$locale])) {
            $locale = isset($locales[I18n::getLocale()]) ? I18n::getLocale() : Locales::default();
        }
        $draft = null;
        $errors = [];
        if ($this->request->is('post') && ($data['step'] ?? '') === 'create') {
            $nodes = array_values(array_filter((array)($data['nodes'] ?? []), 'is_array'));
            $runId = (int)($data['ai_run_id'] ?? 0) ?: null;
            $result = $drafter->create($nodes, $parentId, $locale, $runId);
            if (!$result['errors']) {
                $this->Flash->success(__n(
                    '{0} competency added from the draft.',
                    '{0} competencies added from the draft.',
                    $result['created'],
                    $result['created'],
                ) . ($result['skipped'] ? ' ' . __n('{0} left out.', '{0} left out.', $result['skipped'], $result['skipped']) : ''));

                return $this->redirect($parentId !== null ? ['action' => 'view', $parentId] : ['action' => 'index']);
            }
            $errors = $result['errors'];
            $draft = ['nodes' => $nodes, 'notes' => (string)($data['notes'] ?? ''), 'run_id' => $runId];
        } elseif ($this->request->is('post')) {
            $material = trim((string)($data['material'] ?? ''));
            $file = $data['file'] ?? null;
            if ($file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_OK) {
                $name = strtolower((string)$file->getClientFilename());
                if (!preg_match('/\.(txt|md|markdown|csv)$/', $name)) {
                    $this->Flash->error(__('Upload a text file (.txt or .md), or paste the text.'));
                } else {
                    $material = trim($material . "\n\n" . (string)$file->getStream());
                }
            }
            if ($material === '') {
                $this->Flash->error(__('Paste the material, or upload it as a text file.'));
            } elseif (!mb_check_encoding($material, 'UTF-8')) {
                $this->Flash->error(__('The file is not UTF-8 text.'));
            } else {
                try {
                    $draft = $drafter->draft($material, $parentId, (string)Locale::getDisplayName($locale, 'en'));
                    $draft['nodes'] = array_map(fn(array $node) => $node + ['keep' => $node['existing'] === null ? '1' : ''], $draft['nodes']);
                } catch (AiUnavailableException $e) {
                    $this->Flash->error($e->userMessage());
                }
            }
            $this->set('material', $material);
        }
        if ($draft !== null) {
            $this->set('review', $this->reviewRows($draft['nodes']));
        }
        $this->set(compact('draft', 'errors', 'parentId', 'locale', 'locales'));
        $this->set('parentOptions', $drafter->parentOptions());
        $this->set('verbs', $this->verbOptions());

        return null;
    }

    /**
     * The draft's nodes as the review shows them: depth, the existing node a node is mapped onto,
     * and existing sub-competencies similar to a new one.
     *
     * @param list<array<string, mixed>> $nodes Nodes
     * @return list<array{node: array<string, mixed>, depth: int, existing: \App\Model\Entity\Competency|null, similar: list<array{competency: \App\Model\Entity\Competency, score: float}>}>
     */
    protected function reviewRows(array $nodes): array
    {
        $depths = [];
        $out = [];
        foreach ($nodes as $node) {
            $parent = (string)($node['parent'] ?? '');
            $depth = $parent !== '' && isset($depths[$parent]) ? $depths[$parent] + 1 : 0;
            $depths[(string)($node['ref'] ?? '')] = $depth;
            $existingId = (int)($node['existing'] ?? 0);
            $existing = $existingId > 0 ? $this->Competencies->find()->contain(['Verbs'])->where(['Competencies.id' => $existingId])->first() : null;
            $similar = [];
            if ($existing === null && ($node['level'] ?? '') === CompetenciesTable::SUB) {
                $similar = $this->Competencies->similar((string)($node['body'] ?? ''), null, 3);
            }
            $out[] = ['node' => $node, 'depth' => $depth, 'existing' => $existing instanceof Competency ? $existing : null, 'similar' => $similar];
        }

        return $out;
    }

    /**
     * Existing sub-competencies with a similar body, as the author types (JSON).
     *
     * @return \Cake\Http\Response
     */
    public function similar(): Response
    {
        $exclude = $this->request->getQuery('exclude');
        $results = [];
        foreach ($this->Competencies->similar((string)$this->request->getQuery('body', ''), $exclude ? (int)$exclude : null) as $hit) {
            $results[] = [
                'id' => $hit['competency']->get('id'),
                'text' => $hit['competency']->text,
                'score' => $hit['score'],
                'url' => $this->request->getAttribute('webroot') . 'competencies/view/' . $hit['competency']->get('id'),
            ];
        }

        return $this->response->withType('application/json')->withStringBody((string)json_encode(['similar' => $results]));
    }

    /**
     * The AI statement check (JSON).
     *
     * @param \App\Ai\AiClient $client AI gateway
     * @return \Cake\Http\Response
     */
    public function checkStatement(AiClient $client): Response
    {
        $this->request->allowMethod(['post']);
        $verbId = (int)$this->request->getData('verb_id');
        $body = trim((string)$this->request->getData('body'));
        if (!$verbId || $body === '') {
            return $this->json(['error' => __('Choose a verb and write the body first.')], 422);
        }
        $parentId = $this->request->getData('parent_id');
        $path = [];
        if ($parentId) {
            foreach ($this->Competencies->find('path', for: (int)$parentId)->all() as $node) {
                $path[] = $node->text;
            }
        }
        $recordId = $this->request->getData('id') ? (int)$this->request->getData('id') : null;
        try {
            return $this->json((new CompetencyAssistant($client))->checkStatement($path, $verbId, $body, $recordId));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * @param \App\Model\Entity\Competency $competency Node
     * @param \Cake\Datasource\EntityInterface|null $parent Its parent
     * @return \Cake\Http\Response|null
     */
    protected function renderForm(Competency $competency, ?EntityInterface $parent): ?Response
    {
        $level = $competency->level;
        $this->set(compact('competency', 'parent', 'level'));
        $this->set('path', $parent ? [...$this->Competencies->ancestors((int)$parent->get('id')), $parent] : []);
        $this->set('verbs', $this->verbOptions());
        $this->set('locales', Locales::active());
        $parentLevel = CompetenciesTable::PARENT_LEVEL[$level];
        $this->set('parents', $parentLevel === null ? [] : $this->Competencies->find('ordered')
            ->where(['Competencies.level' => $parentLevel])
            ->all()
            ->combine('id', fn(Competency $c) => $c->text)
            ->toArray());
        $this->set('aiEnabled', (new CompetencyAssistant(AiClient::fromSettings()))->isEnabled());
        $this->viewBuilder()->setTemplate('form');

        return null;
    }

    /**
     * Fields an author sets.
     *
     * @param bool $new New node
     * @return list<string>
     */
    protected function editable(bool $new): array
    {
        return ['key', 'label', 'verb_id', 'body', 'reference_locale', '_translations', ...($new ? ['level'] : []), 'parent_id'];
    }

    /**
     * Active verbs grouped by domain, for the select.
     *
     * @return array<string, array<int, string>>
     */
    protected function verbOptions(): array
    {
        $options = [];
        $verbs = $this->fetchTable('Verbs')->find()
            ->contain(['VerbDomains'])
            ->where(['Verbs.active' => true])
            ->orderByAsc('VerbDomains.sort_order')
            ->orderByAsc('Verbs.sort_order')
            ->all();
        foreach ($verbs as $verb) {
            $options[(string)$verb->get('verb_domain')?->get('name')][$verb->get('id')] = (string)$verb->get('name');
        }

        return $options;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $record Record
     * @return bool
     */
    protected function mayRestore(EntityInterface $record): bool
    {
        return (new AccessPolicy())->canManageCompetencies($this->userData());
    }

    /**
     * @param \Cake\Datasource\EntityInterface $record Node
     * @return string
     */
    protected function revisionTitle(EntityInterface $record): string
    {
        return $record instanceof Competency ? $record->text : '';
    }

    /**
     * @param string $id Node id
     * @return \Cake\Datasource\EntityInterface
     */
    protected function loadForRevisions(string $id): EntityInterface
    {
        return $this->Competencies->get($id, contain: ['Verbs']);
    }

    /**
     * Depth of each node (0 for an area), from the parents.
     *
     * @param list<\App\Model\Entity\Competency> $nodes Nodes in tree order
     * @return array<int, int>
     */
    protected function depths(array $nodes): array
    {
        $depths = [];
        foreach ($nodes as $node) {
            $fallback = (int)array_search($node->level, array_keys(CompetenciesTable::PARENT_LEVEL), true);
            $depths[$node->id] = $node->parent_id === null ? 0 : ($depths[(int)$node->parent_id] ?? $fallback) + 1;
        }

        return $depths;
    }

    /**
     * Nodes whose text holds every word, with their paths.
     *
     * @param list<\App\Model\Entity\Competency> $nodes Nodes in tree order
     * @param string $query Query
     * @return list<array{node: \App\Model\Entity\Competency, path: list<\App\Model\Entity\Competency>}>
     */
    protected function search(array $nodes, string $query): array
    {
        $words = CompetenciesTable::significantWords($query) ?: array_filter([mb_strtolower(trim($query))]);
        $byId = [];
        foreach ($nodes as $node) {
            $byId[$node->id] = $node;
        }
        $matches = [];
        foreach ($nodes as $node) {
            $text = HelpSearch::fold($node->text . ' ' . $node->key);
            foreach ($words as $word) {
                if (!str_contains($text, $word)) {
                    continue 2;
                }
            }
            $path = [];
            for ($parent = $byId[$node->parent_id ?? 0] ?? null; $parent !== null; $parent = $byId[$parent->parent_id ?? 0] ?? null) {
                array_unshift($path, $parent);
            }
            $matches[] = ['node' => $node, 'path' => $path];
        }

        return $matches;
    }

    /**
     * @param array<string, mixed> $data Data
     * @param int $status HTTP status
     * @return \Cake\Http\Response
     */
    protected function json(array $data, int $status = 200): Response
    {
        return $this->response->withStatus($status)->withType('application/json')->withStringBody((string)json_encode($data));
    }
}
