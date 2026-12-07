<?php
declare(strict_types=1);

namespace App\Service\Competencies;

use App\Ai\AiClient;
use App\Ai\AiRequest;
use App\Ai\JsonAnswer;
use App\Model\Entity\Competency;
use App\Model\Table\CompetenciesTable;
use Cake\ORM\Locator\LocatorAwareTrait;
use Throwable;

/**
 * Draft a branch of the hierarchy from material the organization owns (a job description, an
 * occupational standard, an old course outline), with AI (category `drafting`), then create the
 * nodes a competency manager kept.
 *
 * The model is given the material, the part of the hierarchy the branch goes under and the verb
 * taxonomy. It answers with a flat list of nodes, parents before children, each either new or
 * mapped onto an existing node; code checks the levels, the verbs and the existing ids before
 * anyone sees it. Nothing is written until the reviewed list is posted back to create().
 */
class BranchDrafter
{
    use LocatorAwareTrait;

    public const CATEGORY = 'drafting';

    /**
     * @param \App\Ai\AiClient $client Gateway
     */
    public function __construct(private readonly AiClient $client)
    {
    }

    /**
     * Whether drafting is offered.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->client->isOffered(self::CATEGORY, 'Competencies');
    }

    /**
     * Where a branch can go: the top (a new area), or under an area, a general or a specific
     * competency.
     *
     * @return array<int|string, string> '' => the top, id => path
     */
    public function parentOptions(): array
    {
        /** @var array<int, \App\Model\Entity\Competency> $all */
        $all = $this->competencies()->find('ordered')->all()->indexBy('id')->toArray();
        $paths = CompetencyPicker::paths($all);
        $options = ['' => __('At the top (new competency areas)')];
        foreach ($all as $id => $node) {
            if ($node->level !== CompetenciesTable::SUB) {
                $options[$id] = trim(($paths[$id] ? $paths[$id] . ' › ' : '') . $node->text);
            }
        }

        return $options;
    }

    /**
     * Ask for a draft.
     *
     * @param string $material The material, as text
     * @param int|null $parentId Where the branch goes (null: the top)
     * @param string $language Language to write in (English name)
     * @return array{nodes: list<array{ref: string, parent: string|null, level: string, existing: int|null, label: string, verb_id: int|null, body: string}>, notes: string, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function draft(string $material, ?int $parentId, string $language): array
    {
        $table = $this->competencies();
        $parent = $parentId !== null ? $table->get($parentId) : null;
        $topLevel = CompetenciesTable::childLevel($parent?->get('level'));
        /** @var array<int, \App\Model\Entity\Competency> $all */
        $all = $table->find('ordered')->all()->indexBy('id')->toArray();
        // The existing part of the hierarchy under the parent (or all of it), to map onto.
        $existing = [];
        $levels = [];
        foreach ($all as $id => $node) {
            if ($parent === null || ($node->get('lft') > $parent->get('lft') && $node->get('rght') < $parent->get('rght'))) {
                $existing[$id] = $node;
                $levels['C' . $id] = $node->level;
            }
        }
        $lines = [];
        foreach ($existing as $id => $node) {
            $lines[] = sprintf(
                'C%d | %s | parent %s | %s',
                $id,
                $node->level,
                $node->parent_id !== null && isset($existing[$node->parent_id]) ? 'C' . $node->parent_id : '(top of the branch)',
                $node->text,
            );
        }
        $verbs = $this->fetchTable('Verbs')->find()->contain(['VerbDomains'])->where(['Verbs.active' => true])->orderByAsc('Verbs.sort_order')->all();
        $catalogue = [];
        foreach ($verbs as $verb) {
            $domain = $verb->get('verb_domain')?->get('key');
            $catalogue[] = sprintf('%s | %s | %s | %s', $verb->get('key'), $verb->get('name'), $domain, $verb->get('definition'));
        }
        $prompt = implode("\n", [
            'The branch goes ' . ($parent instanceof Competency ? 'under the ' . $parent->level . ' "' . $parent->text . '"' : 'at the top of the hierarchy')
                . '; its first nodes are ' . $topLevel . ' competencies.',
            '',
            'Existing competencies there (id | level | parent | text):',
            $lines ? implode("\n", $lines) : '(none)',
            '',
            'Verbs available (key | name | domain | definition):',
            implode("\n", $catalogue),
            '',
            'Material:',
            $material,
        ]);
        $system = implode("\n", [
            'You draft a branch of an organization\'s competency hierarchy from material it owns. The hierarchy has four levels:',
            'area > general > specific > sub. Areas, general and specific competencies have a label; a sub-competency is an action',
            'verb from the list followed by a body (what the person does, observable and measurable: one competency, not two joined',
            'by "and"; a performance, not a topic). Each node\'s parent is one level up.',
            'Use the existing competencies where they already say the same thing: give such a node "existing": "C<id>" and its',
            'level, and put new nodes under it; never invent ids. New nodes get "existing": null.',
            'List nodes flat, parents before children, each with a "ref" (n1, n2, …) and "parent": the ref of a node above it in',
            'the list, an existing "C<id>", or null for the top of the branch.',
            'Write labels and bodies in ' . $language . ', and one or two sentences of notes (what you left out and why).',
            'Answer with a JSON object only: {"nodes": [{"ref": "n1", "parent": null, "level": "<level>", "existing": null,'
                . ' "label": "…"}, {"ref": "n2", "parent": "n1", "level": "sub", "existing": null, "verb": "<verb key>", "body": "…"}],'
                . ' "notes": "…"}',
        ]);
        $verbKeys = $verbs->combine('key', 'id')->toArray();
        $response = $this->client->run(
            new AiRequest('competency.draft_branch', self::CATEGORY, $prompt, $system, 'Competencies', $parentId),
            fn(string $answer): ?string => $this->problem(JsonAnswer::decode($answer), $topLevel, $levels, $verbKeys),
        );
        $data = (array)JsonAnswer::decode($response->text);
        $nodes = [];
        foreach ((array)$data['nodes'] as $node) {
            $sub = $node['level'] === CompetenciesTable::SUB;
            $nodes[] = [
                'ref' => (string)$node['ref'],
                'parent' => isset($node['parent']) ? (string)$node['parent'] : null,
                'level' => (string)$node['level'],
                'existing' => isset($node['existing']) ? (int)substr((string)$node['existing'], 1) : null,
                'label' => $sub ? '' : trim((string)($node['label'] ?? '')),
                'verb_id' => $sub && isset($node['verb']) ? (int)$verbKeys[$node['verb']] : null,
                'body' => $sub ? trim((string)($node['body'] ?? '')) : '',
            ];
        }

        return ['nodes' => $nodes, 'notes' => trim((string)($data['notes'] ?? '')), 'run_id' => $response->runId];
    }

    /**
     * What is wrong with an answer, or null.
     *
     * @param array<string, mixed>|null $data Decoded answer
     * @param string|null $topLevel Level of the branch's first nodes
     * @param array<string, string> $levels Existing ids given (C<id>) => level
     * @param array<string, int> $verbKeys Verb keys => ids
     * @return string|null
     */
    private function problem(?array $data, ?string $topLevel, array $levels, array $verbKeys): ?string
    {
        if ($data === null || !is_array($data['nodes'] ?? null) || $data['nodes'] === []) {
            return 'no nodes';
        }
        $known = [];
        foreach ($data['nodes'] as $node) {
            if (!is_array($node) || !is_string($node['ref'] ?? null) || isset($known[$node['ref']]) || isset($levels[$node['ref']])) {
                return 'a node without a ref of its own';
            }
            $parent = $node['parent'] ?? null;
            $parentLevel = $parent === null ? CompetenciesTable::PARENT_LEVEL[(string)$topLevel] ?? null : ($known[$parent] ?? $levels[$parent] ?? false);
            if ($parentLevel === false) {
                return 'a parent that is neither earlier in the list nor given';
            }
            $level = $node['level'] ?? null;
            if (!is_string($level) || !array_key_exists($level, CompetenciesTable::PARENT_LEVEL) || CompetenciesTable::PARENT_LEVEL[$level] !== $parentLevel) {
                return 'a level that does not fit under its parent';
            }
            $existing = $node['existing'] ?? null;
            if ($existing !== null && ($levels[$existing] ?? null) !== $level) {
                return 'an existing id that was not given, or at another level';
            }
            if ($existing === null) {
                if ($level === CompetenciesTable::SUB) {
                    if (!isset($verbKeys[$node['verb'] ?? '']) || !is_string($node['body'] ?? null) || trim($node['body']) === '') {
                        return 'a sub-competency without a known verb or a body';
                    }
                } elseif (!is_string($node['label'] ?? null) || trim($node['label']) === '') {
                    return 'a node without a label';
                }
            }
            $known[$node['ref']] = $level;
        }

        return null;
    }

    /**
     * Create the nodes that were kept, all or nothing. An existing node is used as it is; a new
     * node whose parent was not kept is skipped, with what is under it.
     *
     * @param list<array<string, mixed>> $nodes Reviewed nodes: ref, parent, level, existing, keep, label, verb_id, body
     * @param int|null $parentId Where the branch goes
     * @param string $locale Language the texts are written in
     * @param int|null $runId AI run the draft came from
     * @return array{created: int, skipped: int, errors: list<string>}
     */
    public function create(array $nodes, ?int $parentId, string $locale, ?int $runId): array
    {
        $table = $this->competencies();
        $result = ['created' => 0, 'skipped' => 0, 'errors' => []];
        try {
            $table->getConnection()->transactional(function () use ($table, $nodes, $parentId, $locale, $runId, &$result): bool {
                $ids = [];
                foreach ($nodes as $node) {
                    $ref = (string)($node['ref'] ?? '');
                    $parent = (string)($node['parent'] ?? '');
                    if ($parent === '') {
                        $parentOf = $parentId;
                    } elseif (str_starts_with($parent, 'C') && ctype_digit(substr($parent, 1))) {
                        $parentOf = (int)substr($parent, 1);
                    } else {
                        $parentOf = $ids[$parent] ?? false;
                    }
                    if (!empty($node['existing'])) {
                        $ids[$ref] = (int)$node['existing'];
                        continue;
                    }
                    if (empty($node['keep']) || $parentOf === false) {
                        $ids[$ref] = false;
                        $result['skipped']++;
                        continue;
                    }
                    $level = CompetenciesTable::childLevel($parentOf === null ? null : (string)$table->get($parentOf)->get('level'));
                    $entity = $table->newEntity([
                        'level' => $level,
                        'parent_id' => $parentOf,
                        'reference_locale' => $locale,
                        'label' => $level === CompetenciesTable::SUB ? null : trim((string)($node['label'] ?? '')),
                        'verb_id' => $level === CompetenciesTable::SUB ? ($node['verb_id'] ?? null) : null,
                        'body' => $level === CompetenciesTable::SUB ? trim((string)($node['body'] ?? '')) : null,
                    ], ['fields' => ['level', 'parent_id', 'reference_locale', 'label', 'verb_id', 'body']]);
                    $entity->set('active', true);
                    if (!$table->save($entity, ['revisionComment' => __('Drafted with AI'), 'aiRunId' => $runId, 'atomic' => false])) {
                        $text = trim((string)($node['label'] ?? '') . ' ' . (string)($node['body'] ?? ''));
                        foreach ($entity->getErrors() as $errors) {
                            foreach ((array)$errors as $message) {
                                $result['errors'][] = $text . ': ' . (is_string($message) ? $message : __('not valid'));
                            }
                        }

                        return false;
                    }
                    $ids[$ref] = (int)$entity->get('id');
                    $result['created']++;
                }

                return true;
            });
        } catch (Throwable $e) {
            $result['errors'][] = $e->getMessage();
        }
        if ($result['errors']) {
            $result['created'] = 0;
        }

        return $result;
    }

    /**
     * @return \App\Model\Table\CompetenciesTable
     */
    private function competencies(): CompetenciesTable
    {
        /** @var \App\Model\Table\CompetenciesTable */
        return $this->fetchTable('Competencies');
    }
}
