<?php
declare(strict_types=1);

namespace App\Service\Competencies;

use App\Ai\AiClient;
use App\Ai\AiRequest;
use App\Ai\JsonAnswer;
use App\I18n\Locales;
use App\Model\Entity\Competency;
use App\Model\Table\CompetenciesTable;
use Cake\Datasource\EntityInterface;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * AI checks for the hierarchy and competency tables (category `analysis`). They propose; nothing
 * here writes a record. Answers are JSON, checked by code before anyone sees them: a verb or an
 * environment the model invented refuses the answer.
 */
class CompetencyAssistant
{
    use LocatorAwareTrait;

    public const CATEGORY = 'analysis';

    /**
     * @param \App\Ai\AiClient $client Gateway
     */
    public function __construct(private readonly AiClient $client)
    {
    }

    /**
     * Whether the checks are offered (a connection serves the category).
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->client->isEnabled(self::CATEGORY);
    }

    /**
     * Whether the checks may be offered for content of this record type.
     *
     * @param string $source Table alias
     * @return bool
     */
    public function isOffered(string $source): bool
    {
        return $this->client->isOffered(self::CATEGORY, $source);
    }

    /**
     * Review a sub-competency statement: right verb domain for what the body describes, one
     * measurable competency, written as a competency rather than a topic.
     *
     * @param array<int, string> $path Ancestors' labels, area first
     * @param int $verbId Verb
     * @param string $body Body
     * @param int|null $recordId Competency being edited
     * @return array{verdict: string, issues: list<string>, suggestion: array{verb: string|null, verb_name: string|null, body: string|null}, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function checkStatement(array $path, int $verbId, string $body, ?int $recordId = null): array
    {
        $verbs = $this->fetchTable('Verbs')->find()->contain(['VerbDomains'])->where(['Verbs.active' => true])->orderByAsc('Verbs.sort_order')->all();
        $chosen = $verbs->firstMatch(['id' => $verbId]) ?? $this->fetchTable('Verbs')->get($verbId, contain: ['VerbDomains']);
        $catalogue = [];
        foreach ($verbs as $verb) {
            $catalogue[] = sprintf(
                '%s | %s | %s%s | %s',
                $verb->get('key'),
                $verb->get('name'),
                $verb->get('verb_domain')?->get('key'),
                $verb->get('rank') ? ' rank ' . $verb->get('rank') : ($verb->get('complexity') ? ' ' . $verb->get('complexity') : ''),
                $verb->get('definition'),
            );
        }
        $prompt = implode("\n", [
            'Competency path: ' . ($path ? implode(' > ', $path) : '(none)'),
            sprintf('Verb: %s (%s, domain %s)', $chosen->get('name'), $chosen->get('key'), $chosen->get('verb_domain')?->get('key')),
            'Body: ' . $body,
            'Statement as displayed: ' . trim($chosen->get('name') . ' ' . $body),
            '',
            'Verbs available (key | name | domain and level | definition):',
            implode("\n", $catalogue),
        ]);
        $system = implode("\n", [
            'You review sub-competency statements for an organization that trains people against defined competencies.',
            'A sub-competency is an action verb from the taxonomy followed by a body; it is the unit a learning object is built around.',
            'Check: (1) the verb\'s domain fits what the body describes (cognitive: knowing and thinking; affective: attitudes and values;',
            'psychomotor: physical skill); (2) it is one observable, measurable competency, not two joined by "and"; (3) the body states',
            'a performance, not a topic or a course title; (4) the body reads naturally after the verb, in the statement\'s language.',
            'Answer with a JSON object only:',
            '{"verdict": "ok" or "revise", "issues": ["…"], "suggestion": {"verb": "<a verb key from the list, or null>", "body": "<a better body, or null>"}}',
            'Keep the body in the language it is written in. Write the issues in ' . $this->languageName() . ', one short sentence each.',
            'If the statement is sound, answer {"verdict": "ok", "issues": [], "suggestion": {"verb": null, "body": null}}.',
        ]);
        $keys = $verbs->extract('key')->toList();
        $response = $this->client->run(
            new AiRequest('competency.statement_check', self::CATEGORY, $prompt, $system, 'Competencies', $recordId),
            function (string $answer) use ($keys): ?string {
                $data = JsonAnswer::decode($answer);
                if ($data === null || !in_array($data['verdict'] ?? null, ['ok', 'revise'], true) || !is_array($data['issues'] ?? null)) {
                    return 'not the expected JSON';
                }
                $verb = $data['suggestion']['verb'] ?? null;

                return $verb !== null && !in_array($verb, $keys, true) ? "unknown verb {$verb}" : null;
            },
        );
        $data = (array)JsonAnswer::decode($response->text);
        $verbKey = $data['suggestion']['verb'] ?? null;
        $suggested = $verbKey !== null ? $verbs->firstMatch(['key' => $verbKey]) : null;

        return [
            'verdict' => (string)$data['verdict'],
            'issues' => array_values(array_map('strval', array_filter((array)$data['issues'], 'is_scalar'))),
            'suggestion' => [
                'verb' => $verbKey,
                'verb_id' => $suggested?->get('id'),
                'verb_name' => $suggested?->get('name'),
                'body' => isset($data['suggestion']['body']) && is_string($data['suggestion']['body']) ? $data['suggestion']['body'] : null,
            ],
            'run_id' => $response->runId,
        ];
    }

    /**
     * Review a competency table's environments: rows whose verb and environment do not match the
     * job, with a suggested environment and the reason.
     *
     * @param \Cake\Datasource\EntityInterface $table Competency table
     * @param list<array{competency: \App\Model\Entity\Competency, code: string}> $rows Rows in order
     * @return array{rows: list<array{row: int, problem: string, suggested: string, reason: string}>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function checkEnvironments(EntityInterface $table, array $rows): array
    {
        $environments = $this->fetchTable('PerformanceEnvironments')->find()->where(['active' => true])->orderByAsc('sort_order')->all();
        $codes = $environments->extract('code')->toList();
        $lines = [];
        foreach ($rows as $i => $row) {
            /** @var \App\Model\Entity\Competency $competency */
            $competency = $row['competency'];
            $lines[] = sprintf('%d | %s | %s | %s', $i + 1, $this->domain($competency), $row['code'], $competency->text);
        }
        $definitions = [];
        foreach ($environments as $environment) {
            $definitions[] = sprintf('%s: %s. %s', $environment->get('code'), $environment->get('name'), $environment->get('definition'));
        }
        $prompt = implode("\n", [
            'Job: ' . $table->get('title') . ($table->get('job') ? ' (' . $table->get('job') . ')' : ''),
            'Description: ' . ($table->get('description') ?: '(none)'),
            '',
            'Performance environments:',
            implode("\n", $definitions),
            '',
            'Rows (number | verb domain | environment | competency):',
            implode("\n", $lines),
        ]);
        $system = implode("\n", [
            'You review a competency table: for one job, each competency has the performance environment where the person must demonstrate it.',
            'Usual guideline: cognitive verbs at X or A, psychomotor verbs at S, O or P, affective verbs anywhere; but judge each row for this job.',
            'Flag only rows where the environment does not fit the verb or what this job needs, with the environment you would choose and why.',
            'Answer with a JSON object only: {"rows": [{"row": <number>, "problem": "…", "suggested": "<an environment code>", "reason": "…"}]}',
            'Write problem and reason in ' . $this->languageName() . ', one short sentence each. If every row fits, answer {"rows": []}.',
        ]);
        $count = count($rows);
        $response = $this->client->run(
            new AiRequest('competency_table.environment_check', self::CATEGORY, $prompt, $system, 'CompetencyTables', $table->get('id')),
            function (string $answer) use ($codes, $count): ?string {
                $data = JsonAnswer::decode($answer);
                if ($data === null || !is_array($data['rows'] ?? null)) {
                    return 'not the expected JSON';
                }
                foreach ($data['rows'] as $row) {
                    if (!is_array($row) || !is_int($row['row'] ?? null) || $row['row'] < 1 || $row['row'] > $count) {
                        return 'a row number that is not in the table';
                    }
                    if (!in_array($row['suggested'] ?? null, $codes, true)) {
                        return 'an environment code that does not exist';
                    }
                }

                return null;
            },
        );
        $out = [];
        foreach ((array)(JsonAnswer::decode($response->text)['rows'] ?? []) as $row) {
            $out[] = [
                'row' => (int)$row['row'],
                'problem' => (string)($row['problem'] ?? ''),
                'suggested' => (string)$row['suggested'],
                'reason' => (string)($row['reason'] ?? ''),
            ];
        }

        return ['rows' => $out, 'run_id' => $response->runId];
    }

    /**
     * Draft a table's rows from the job's description: competencies of the hierarchy, each at the
     * environment the job needs and why, and the competencies the hierarchy lacks for it.
     *
     * Offered are the active sub-competencies and specific competencies (a table may list a
     * specific competency as a whole). Nothing is written: the rows fill the editor.
     *
     * @param string $title Table title
     * @param string $job Job or role
     * @param string $description Description of the job
     * @param string $language Language to write in (English name)
     * @param int|null $id Table being edited
     * @return array{rows: list<array{competency_id: int, performance_environment_id: int, code: string, text: string, path: string, domain: string, reason: string}>, missing: list<array{statement: string, code: string, reason: string}>, notes: string, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function draftTable(string $title, string $job, string $description, string $language, ?int $id = null): array
    {
        /** @var \App\Model\Table\CompetenciesTable $competencies */
        $competencies = $this->fetchTable('Competencies');
        /** @var array<int, \App\Model\Entity\Competency> $all */
        $all = $competencies->find('ordered')->all()->indexBy('id')->toArray();
        $nodes = array_filter($all, fn(Competency $node) => in_array($node->level, [CompetenciesTable::SPECIFIC, CompetenciesTable::SUB], true));
        $paths = CompetencyPicker::paths($all);
        $catalogue = [];
        foreach ($nodes as $nodeId => $node) {
            $catalogue[] = sprintf('C%d | %s | %s | %s › %s', $nodeId, $node->level, $this->domain($node), $paths[$nodeId] ?? '', $node->text);
        }
        $environments = $this->fetchTable('PerformanceEnvironments')->find()->where(['active' => true])->orderByAsc('sort_order')->all();
        $definitions = [];
        foreach ($environments as $environment) {
            $definitions[] = sprintf('%s: %s. %s', $environment->get('code'), $environment->get('name'), $environment->get('definition'));
        }
        $prompt = implode("\n", [
            'Table: ' . ($title !== '' ? $title : '(no title yet)'),
            'Job or role: ' . ($job !== '' ? $job : '(not given)'),
            'Description of the job:',
            $description,
            '',
            'Performance environments:',
            implode("\n", $definitions),
            '',
            'Competencies of the hierarchy (id | level | verb domain | path > competency):',
            $catalogue ? implode("\n", $catalogue) : '(none yet)',
        ]);
        $system = implode("\n", [
            'You draft a competency table: what one job requires, as competencies from the organization\'s hierarchy, each with the',
            'performance environment where the person must demonstrate it for this job.',
            'Choose only competencies this job needs, from the list, by id; usually sub-competencies, a specific competency only when the',
            'job needs all of it. Order them as the job would be learned. Usual guideline: cognitive verbs at X or A, psychomotor verbs',
            'at S, O or P, affective verbs anywhere; but choose for this job. Give a reason for each row, one short sentence.',
            'Then list, as missing, competencies the job needs that the hierarchy lacks, written as a statement (action verb first),',
            'each with the environment you would choose and why. Add one or two sentences of notes.',
            'Write reasons, missing statements and notes in ' . $language . '.',
            'Answer with a JSON object only: {"rows": [{"competency": "C<id>", "environment": "<code>", "reason": "…"}],'
                . ' "missing": [{"statement": "…", "environment": "<code>", "reason": "…"}], "notes": "…"}',
        ]);
        $keys = array_map(fn($k) => 'C' . $k, array_keys($nodes));
        $codes = $environments->extract('code')->toList();
        $response = $this->client->run(
            new AiRequest('competency_table.draft', self::CATEGORY, $prompt, $system, 'CompetencyTables', $id),
            function (string $answer) use ($keys, $codes): ?string {
                $data = JsonAnswer::decode($answer);
                if ($data === null || !is_array($data['rows'] ?? null) || !is_array($data['missing'] ?? [])) {
                    return 'not the expected JSON';
                }
                foreach ($data['rows'] as $row) {
                    if (!is_array($row) || !in_array($row['competency'] ?? null, $keys, true)) {
                        return 'a competency that was not given';
                    }
                    if (!in_array($row['environment'] ?? null, $codes, true)) {
                        return 'an environment code that does not exist';
                    }
                }
                foreach ((array)($data['missing'] ?? []) as $row) {
                    if (!is_array($row) || !is_string($row['statement'] ?? null) || !in_array($row['environment'] ?? null, $codes, true)) {
                        return 'a missing competency without a statement or a known environment';
                    }
                }

                return null;
            },
        );
        $data = (array)JsonAnswer::decode($response->text);
        $idByCode = $environments->combine('code', 'id')->toArray();
        $rows = [];
        $seen = [];
        foreach ((array)$data['rows'] as $row) {
            $nodeId = (int)substr((string)$row['competency'], 1);
            if (isset($seen[$nodeId])) {
                continue;
            }
            $seen[$nodeId] = true;
            $node = $nodes[$nodeId];
            $rows[] = [
                'competency_id' => $nodeId,
                'performance_environment_id' => (int)$idByCode[$row['environment']],
                'code' => (string)$row['environment'],
                'text' => $node->text,
                'path' => $paths[$nodeId] ?? '',
                'domain' => $this->domain($node) === 'none' ? '' : $this->domain($node),
                'reason' => trim((string)($row['reason'] ?? '')),
            ];
        }
        $missing = [];
        foreach ((array)($data['missing'] ?? []) as $row) {
            $missing[] = [
                'statement' => trim((string)$row['statement']),
                'code' => (string)$row['environment'],
                'reason' => trim((string)($row['reason'] ?? '')),
            ];
        }

        return ['rows' => $rows, 'missing' => $missing, 'notes' => trim((string)($data['notes'] ?? '')), 'run_id' => $response->runId];
    }

    /**
     * @param \App\Model\Entity\Competency $competency Node with its verb and domain
     * @return string
     */
    private function domain(Competency $competency): string
    {
        return (string)($competency->verb?->get('verb_domain')?->get('key') ?? 'none');
    }

    /**
     * @return string
     */
    private function languageName(): string
    {
        return Locales::active()[I18n::getLocale()] ?? 'English';
    }
}
