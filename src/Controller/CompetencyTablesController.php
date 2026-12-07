<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Ai\AiUnavailableException;
use App\Controller\Traits\RevisionsActionsTrait;
use App\I18n\Locales;
use App\Model\Entity\CompetencyTable;
use App\Model\Table\CompetencyTablesTable;
use App\Policy\AccessPolicy;
use App\Service\Competencies\CompetencyAssistant;
use App\Service\Competencies\CompetencyPicker;
use App\Service\Competencies\EnvironmentGuideline;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\I18n\I18n;
use Locale;

/**
 * Competency tables: read by everyone signed in (and guests when guest access is on); written by
 * competency managers. Rows are edited in the browser and saved with the table, so one save is one
 * revision holding every row.
 *
 * @property \App\Model\Table\CompetencyTablesTable $CompetencyTables
 */
class CompetencyTablesController extends AppController
{
    use RevisionsActionsTrait;

    protected CompetencyTablesTable $CompetencyTables;

    protected string $revisionsTable = 'CompetencyTables';

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \App\Model\Table\CompetencyTablesTable $table */
        $table = $this->fetchTable('CompetencyTables');
        $this->CompetencyTables = $table;
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $retired = (bool)$this->request->getQuery('retired');
        $query = $this->CompetencyTables->find()->orderByAsc('CompetencyTables.title');
        if (!$retired) {
            $query->where(['CompetencyTables.active' => true]);
        }
        $counts = $this->fetchTable('CompetencyTableItems')->find()
            ->select(['competency_table_id', 'n' => $query->func()->count('*')])
            ->groupBy(['competency_table_id'])
            ->all()
            ->combine('competency_table_id', 'n')
            ->toArray();
        $this->set('tables', $query->all());
        $this->set(compact('counts', 'retired'));
    }

    /**
     * The table grouped by the hierarchy (default) or as its ordered list (`?view=list`), with the
     * environment guideline's warnings.
     *
     * @param string $id Table id
     * @return void
     */
    public function view(string $id): void
    {
        $table = $this->loadTable($id);
        $rows = $this->rows($table);
        $this->set('table', $table);
        $this->set('rows', $rows);
        $this->set('groups', $this->grouped($rows));
        $this->set('mode', $this->request->getQuery('view') === 'list' ? 'list' : 'grouped');
        $this->set('environments', $this->fetchTable('PerformanceEnvironments')->find()->orderByAsc('sort_order')->all());
        /** @var \App\Model\Behavior\RevisionsBehavior $revisions */
        $revisions = $this->CompetencyTables->getBehavior('Revisions');
        $this->set('revisionCount', $revisions->findRevisions($id)->count());
        $this->set('aiEnabled', (new CompetencyAssistant(AiClient::fromSettings()))->isEnabled());
        $this->set('curricula', $this->fetchTable('Curricula')->find()
            ->where(['Curricula.competency_table_id' => $id])
            ->orderByAsc('Curricula.title')
            ->all()
            ->toList());
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $table = $this->CompetencyTables->newEmptyEntity();
        if ($this->request->is('post')) {
            $table = $this->patch($table);
            if ($this->CompetencyTables->save($table, ['revisionComment' => $this->request->getData('revision_comment'), 'aiRunId' => $this->aiRunId()])) {
                $this->Flash->success(__('Competency table saved.'));

                return $this->redirect(['action' => 'view', $table->get('id')]);
            }
            $this->Flash->error(__('The competency table could not be saved. Check the form.'));
        }

        return $this->renderForm($table);
    }

    /**
     * @param string $id Table id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $table = $this->CompetencyTables->find('forEditing')
            ->contain(['CompetencyTableItems'])
            ->where(['CompetencyTables.id' => $id])
            ->firstOrFail();
        /** @var \App\Model\Table\EditLocksTable $locks */
        $locks = $this->fetchTable('EditLocks');
        $userId = (string)$this->request->getAttribute('identity')->getIdentifier();
        $held = $locks->acquire('CompetencyTables', $id, $userId);
        if ($this->request->is(['post', 'put', 'patch'])) {
            if ($held !== null) {
                $this->Flash->error(__('{0} is editing this record. Your changes were not saved.', $held->get('user')?->get('username') ?? __('Someone')));
            } else {
                $table = $this->patch($table);
                if ($this->CompetencyTables->save($table, ['revisionComment' => $this->request->getData('revision_comment'), 'aiRunId' => $this->aiRunId()])) {
                    $locks->release('CompetencyTables', $id, $userId);
                    $this->Flash->success(__('Competency table saved.'));

                    return $this->redirect(['action' => 'view', $id]);
                }
                $this->Flash->error(__('The competency table could not be saved. Check the form.'));
            }
        }
        $this->set('lockHeldBy', $held?->get('user')?->get('username'));

        return $this->renderForm($table);
    }

    /**
     * Retire a table or bring it back.
     *
     * @param string $id Table id
     * @return \Cake\Http\Response|null
     */
    public function retire(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $table = $this->CompetencyTables->get($id);
        $table->set('active', !$table->get('active'));
        $this->CompetencyTables->saveOrFail($table, ['revisionComment' => $table->get('active') ? __('Brought back') : __('Retired')]);
        $this->Flash->success($table->get('active') ? __('The competency table is back in use.') : __('The competency table is retired.'));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * The AI environment check on the rows as saved (JSON).
     *
     * @param \App\Ai\AiClient $client AI gateway
     * @param string $id Table id
     * @return \Cake\Http\Response
     */
    public function checkEnvironments(AiClient $client, string $id): Response
    {
        $this->request->allowMethod(['post']);
        $table = $this->loadTable($id);
        $rows = array_map(fn(array $row) => ['competency' => $row['competency'], 'code' => $row['code']], $this->rows($table));
        if (!$rows) {
            return $this->json(['error' => __('The table has no rows yet.')], 422);
        }
        try {
            return $this->json((new CompetencyAssistant($client))->checkEnvironments($table, $rows));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * AI: draft the rows from the form's job and description (JSON). Nothing is saved: the rows
     * fill the editor.
     *
     * @param \App\Ai\AiClient $client AI gateway
     * @return \Cake\Http\Response
     */
    public function draftRows(AiClient $client): Response
    {
        $this->request->allowMethod(['post']);
        $description = trim((string)$this->request->getData('description'));
        if ($description === '') {
            return $this->json(['error' => __('Describe the job first: the draft is made from the description.')], 422);
        }
        $id = (int)$this->request->getData('id');
        $locale = (string)($this->request->getData('reference_locale') ?: I18n::getLocale());
        try {
            return $this->json((new CompetencyAssistant($client))->draftTable(
                trim((string)$this->request->getData('title')),
                trim((string)$this->request->getData('job')),
                $description,
                Locale::getDisplayName(Locales::isActive($locale) ? $locale : Locales::default(), 'en'),
                $id > 0 ? $id : null,
            ));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * The AI run the rows came from, when a draft was used.
     *
     * @return int|null
     */
    protected function aiRunId(): ?int
    {
        $id = (int)$this->request->getData('ai_run_id');

        return $id > 0 ? $id : null;
    }

    /**
     * @param \App\Model\Entity\CompetencyTable $table Table
     * @return \App\Model\Entity\CompetencyTable
     */
    protected function patch(CompetencyTable $table): CompetencyTable
    {
        $data = (array)$this->request->getData();
        if (!is_array($data['competency_table_items'] ?? null)) {
            $data['competency_table_items'] = [];
        }

        /** @var \App\Model\Entity\CompetencyTable */
        return $this->CompetencyTables->patchEntity($table, $data, [
            'fields' => ['key', 'title', 'job', 'owner', 'description', 'reference_locale', '_translations', 'competency_table_items'],
            'associated' => ['CompetencyTableItems'],
        ]);
    }

    /**
     * @param \App\Model\Entity\CompetencyTable $table Table
     * @return \Cake\Http\Response|null
     */
    protected function renderForm(CompetencyTable $table): ?Response
    {
        $this->set('table', $table);
        $this->set((new CompetencyPicker())->viewVars());
        $this->set('locales', Locales::active());
        $this->set('aiDrafting', (new CompetencyAssistant(AiClient::fromSettings()))->isOffered('CompetencyTables'));
        $this->viewBuilder()->setTemplate('form');

        return null;
    }

    /**
     * @param string $id Table id
     * @return \App\Model\Entity\CompetencyTable
     */
    protected function loadTable(string $id): CompetencyTable
    {
        /** @var \App\Model\Entity\CompetencyTable */
        return $this->CompetencyTables->get($id, contain: ['CompetencyTableItems' => [
            'Competencies' => ['Verbs' => ['VerbDomains']],
            'PerformanceEnvironments',
        ]]);
    }

    /**
     * The table's rows with their environment code and guideline warning.
     *
     * @param \App\Model\Entity\CompetencyTable $table Table with its items
     * @return list<array{item: \App\Model\Entity\CompetencyTableItem, competency: \App\Model\Entity\Competency, code: string, warning: string|null}>
     */
    protected function rows(CompetencyTable $table): array
    {
        $rows = [];
        foreach ($table->competency_table_items as $item) {
            /** @var \App\Model\Entity\Competency $competency */
            $competency = $item->competency;
            $code = (string)$item->performance_environment?->get('code');
            $domain = $competency->verb?->get('verb_domain')?->get('key');
            $rows[] = ['item' => $item, 'competency' => $competency, 'code' => $code, 'warning' => EnvironmentGuideline::check($domain, $code)];
        }

        return $rows;
    }

    /**
     * Rows grouped by the hierarchy: every ancestor of a listed node, in tree order, each with the
     * rows that list it (a row can list a specific competency as well as a sub-competency).
     *
     * @param list<array<string, mixed>> $rows Rows
     * @return list<array{node: \App\Model\Entity\Competency, depth: int, rows: list<array<string, mixed>>}>
     */
    protected function grouped(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        /** @var \App\Model\Table\CompetenciesTable $competencies */
        $competencies = $this->fetchTable('Competencies');
        $byNode = [];
        foreach ($rows as $row) {
            $byNode[$row['competency']->id][] = $row;
        }
        $wanted = [];
        $all = $competencies->find('ordered', retired: true)->all()->toList();
        $byId = [];
        foreach ($all as $node) {
            $byId[$node->id] = $node;
        }
        foreach (array_keys($byNode) as $id) {
            for ($node = $byId[$id] ?? null; $node !== null; $node = $byId[$node->parent_id ?? 0] ?? null) {
                $wanted[$node->id] = true;
            }
        }
        $out = [];
        $depth = [];
        foreach ($all as $node) {
            if (!isset($wanted[$node->id])) {
                continue;
            }
            $depth[$node->id] = $node->parent_id === null ? 0 : ($depth[(int)$node->parent_id] ?? 0) + 1;
            $out[] = ['node' => $node, 'depth' => $depth[$node->id], 'rows' => $byNode[$node->id] ?? []];
        }

        return $out;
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
     * @param \Cake\Datasource\EntityInterface $record Table
     * @return string
     */
    protected function revisionTitle(EntityInterface $record): string
    {
        return (string)$record->get('title');
    }

    /**
     * @param string $id Table id
     * @return \Cake\Datasource\EntityInterface
     */
    protected function loadForRevisions(string $id): EntityInterface
    {
        return $this->CompetencyTables->get($id);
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
