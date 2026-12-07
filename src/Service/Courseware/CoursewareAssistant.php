<?php
declare(strict_types=1);

namespace App\Service\Courseware;

use App\Ai\AiClient;
use App\Ai\AiRefusedException;
use App\Ai\AiRequest;
use App\Ai\JsonAnswer;
use App\Model\Entity\Competency;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * AI drafting of courseware (category `drafting`): learning object content, suggested learning
 * activities, exam items. Every answer is a proposal shown in the form; code checks that it names
 * only verbs, environments, strategies, resources and competencies that exist, and attachments the
 * document has.
 */
class CoursewareAssistant
{
    use LocatorAwareTrait;

    public const CATEGORY = 'drafting';

    /**
     * How content is written for each verb domain.
     */
    private const APPROACH = 'Write for the verb\'s domain and level: for cognitive verbs, explain and check understanding;'
        . ' for psychomotor verbs, demonstrate, practise and assess the skill; for affective verbs, discuss, reflect and'
        . ' model the attitude.';

    /**
     * @param \App\Ai\AiClient $client Gateway
     */
    public function __construct(private readonly AiClient $client)
    {
    }

    /**
     * @param string $source Table alias the content is for
     * @return bool
     */
    public function isEnabled(string $source): bool
    {
        return $this->client->isOffered(self::CATEGORY, $source);
    }

    /**
     * Draft a learning object's three texts from its sub-competency, its path and the references it
     * includes.
     *
     * @param \App\Model\Entity\Competency $competency Sub-competency, with its verb and domain
     * @param list<string> $path Ancestors' labels, area first
     * @param list<array{title: string, content: string}> $references Included references
     * @param string $title The learning object's title, if any
     * @param string $language Language to write in (English name)
     * @param list<string> $attachments Attachment names the text may use
     * @param int|null $id Learning object id
     * @return array{fields: array<string, string>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function draftLearningObject(
        Competency $competency,
        array $path,
        array $references,
        string $title,
        string $language,
        array $attachments = [],
        ?int $id = null,
    ): array {
        $refs = [];
        foreach ($references as $reference) {
            $refs[] = '## ' . $reference['title'] . "\n" . mb_substr($reference['content'], 0, 6000);
        }
        $prompt = implode("\n", [
            'Competency path: ' . implode(' > ', $path),
            sprintf('Sub-competency: %s (verb domain: %s%s)', $competency->text, $this->domain($competency), $this->level($competency)),
            'Learning object title: ' . ($title !== '' ? $title : '(none yet)'),
            'Attachments available: ' . ($attachments ? implode(', ', $attachments) : '(none)'),
            '',
            'References it includes (shown to learners after the reference information; do not repeat them):',
            $refs ? implode("\n\n", $refs) : '(none)',
        ]);
        $system = implode("\n", [
            'You draft a learning object for competency-based training. A learning object is built around one sub-competency and has:',
            '- reference_information: what the learner reads to acquire the competency (the Reference Manual);',
            '- instructor_information: how to teach it and check it was acquired (the Instructor Manual);',
            '- workbook_information: exercises the learner does (the Learner Workbook).',
            self::APPROACH,
            'Write Markdown with short sections (## headings), lists where they help, no title line. Write in ' . $language . '.',
            'Link to an attachment only by a name from the list, as attachment:<name>. Do not invent facts the references contradict.',
            'Answer with a JSON object only: {"reference_information": "…", "instructor_information": "…", "workbook_information": "…"}',
        ]);
        $keys = ['reference_information', 'instructor_information', 'workbook_information'];
        $response = $this->client->run(
            new AiRequest('learning_object.draft', self::CATEGORY, $prompt, $system, 'LearningObjects', $id),
            function (string $answer) use ($keys, $attachments): ?string {
                $data = JsonAnswer::decode($answer);
                foreach ($keys as $key) {
                    if (!is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                        return "field {$key} missing";
                    }
                    $problem = MarkdownGuard::unknownAttachment($data[$key], $attachments);
                    if ($problem !== null) {
                        return $problem;
                    }
                }

                return null;
            },
        );
        $data = (array)JsonAnswer::decode($response->text);

        return ['fields' => array_map('strval', array_intersect_key($data, array_flip($keys))), 'run_id' => $response->runId];
    }

    /**
     * Suggest learning activities that teach a set of learning objects.
     *
     * @param list<array{title: string, competency: \App\Model\Entity\Competency}> $objects Learning objects
     * @param string|null $environment Required environment code, if chosen
     * @param string $language Language to write in (English name)
     * @return array{activities: list<array<string, mixed>>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function suggestActivities(array $objects, ?string $environment, string $language): array
    {
        $environments = $this->fetchTable('PerformanceEnvironments')->find()->where(['active' => true])->orderByAsc('sort_order')->all();
        $lookups = $this->fetchTable('Lookups')->find()->contain(['ParentLookups'])->where(['Lookups.active' => true])->orderByAsc('Lookups.sort_order')->all();
        $strategies = $lookups->filter(fn($l) => $l->get('type') === 'learning_strategy');
        $resources = $lookups->filter(fn($l) => $l->get('type') === 'resource');
        $lines = [];
        foreach ($objects as $i => $object) {
            $competency = $object['competency'];
            $lines[] = sprintf('%d. %s: %s (%s%s)', $i + 1, $object['title'], $competency->text, $this->domain($competency), $this->level($competency));
        }
        $prompt = implode("\n", [
            'Learning objects to teach:',
            implode("\n", $lines),
            'Required environment: ' . ($environment ?? '(not chosen)'),
            '',
            'Performance environments (code: name. definition):',
            implode("\n", $environments->map(fn($e) => sprintf('%s: %s. %s', $e->get('code'), $e->get('name'), $e->get('definition')))->toList()),
            '',
            'Learning strategies (key | strategy › method):',
            implode("\n", $strategies->map(fn($l) => $l->get('key') . ' | ' . $this->strategyName($l))->toList()),
            '',
            'Resources (key | name):',
            implode("\n", $resources->map(fn($l) => $l->get('key') . ' | ' . $l->get('name'))->toList()),
        ]);
        $system = implode("\n", [
            'You suggest learning activities for competency-based training: how the learning objects are taught and practised.',
            'Suit each activity to the environment: a classroom briefing or reading for A, a scenario or simulation for S, supervised',
            'practice for O or P. ' . self::APPROACH,
            'Suggest one to three activities. For each: a short title, the environment code, a delivery time in minutes, learning',
            'strategy keys and resource keys from the lists (none if nothing fits), and an aim of one or two sentences (Markdown).',
            'Write titles and aims in ' . $language . '.',
            'Answer with a JSON object only: {"activities": [{"title": "…", "environment": "<code>", "delivery_minutes": <number>,'
                . ' "strategies": ["<key>"], "resources": ["<key>"], "aim": "…"}]}',
        ]);
        $codes = $environments->extract('code')->toList();
        $strategyKeys = $strategies->extract('key')->toList();
        $resourceKeys = $resources->extract('key')->toList();
        $response = $this->client->run(
            new AiRequest('learning_activity.suggest', self::CATEGORY, $prompt, $system, 'LearningActivities'),
            function (string $answer) use ($codes, $strategyKeys, $resourceKeys): ?string {
                $data = JsonAnswer::decode($answer);
                if (!is_array($data['activities'] ?? null) || $data['activities'] === []) {
                    return 'no activities';
                }
                foreach ($data['activities'] as $activity) {
                    if (!is_array($activity) || !is_string($activity['title'] ?? null) || trim($activity['title']) === '') {
                        return 'an activity without a title';
                    }
                    if (!in_array($activity['environment'] ?? null, $codes, true)) {
                        return 'an environment code that does not exist';
                    }
                    $minutes = $activity['delivery_minutes'] ?? null;
                    if (!is_int($minutes) || $minutes < 1 || $minutes > 10000) {
                        return 'a delivery time that is not a number of minutes';
                    }
                    if (array_diff((array)($activity['strategies'] ?? []), $strategyKeys) || array_diff((array)($activity['resources'] ?? []), $resourceKeys)) {
                        return 'a strategy or resource that does not exist';
                    }
                }

                return null;
            },
        );
        $byKey = fn($collection) => $collection->combine('key', 'id')->toArray();
        $environmentIds = $environments->combine('code', 'id')->toArray();
        $strategyIds = $byKey($strategies);
        $resourceIds = $byKey($resources);
        $out = [];
        foreach ((array)(JsonAnswer::decode($response->text)['activities'] ?? []) as $activity) {
            $out[] = [
                'title' => (string)$activity['title'],
                'environment' => (string)$activity['environment'],
                'performance_environment_id' => $environmentIds[$activity['environment']] ?? null,
                'delivery_minutes' => (int)$activity['delivery_minutes'],
                'strategies' => array_values(array_map(fn($k) => $strategyIds[$k], (array)($activity['strategies'] ?? []))),
                'resources' => array_values(array_map(fn($k) => $resourceIds[$k], (array)($activity['resources'] ?? []))),
                'aim' => (string)($activity['aim'] ?? ''),
            ];
        }

        return ['activities' => $out, 'run_id' => $response->runId];
    }

    /**
     * Draft exam items for sub-competencies: questions and answers for cognitive ones, practical
     * checklists with marking criteria for psychomotor ones. Each item names what it assesses.
     *
     * @param list<\App\Model\Entity\Competency> $competencies Sub-competencies, with verbs and domains
     * @param string $language Language to write in (English name)
     * @param int|null $id Exam id
     * @return array{items: list<array{competency_id: int, competency: string, question: string, answer: string, marking: string}>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function draftExamItems(array $competencies, string $language, ?int $id = null): array
    {
        if ($competencies === []) {
            throw new AiRefusedException('No competencies to assess.');
        }
        $byKey = [];
        $lines = [];
        foreach ($competencies as $competency) {
            $byKey[(string)$competency->key] = $competency;
            $lines[] = sprintf('%s | %s | %s%s', $competency->key, $competency->text, $this->domain($competency), $this->level($competency));
        }
        $prompt = "Sub-competencies to assess (key | statement | domain):\n" . implode("\n", $lines);
        $system = implode("\n", [
            'You draft exam items for competency-based training. Each item assesses one sub-competency at the level of its verb:',
            'recall or understanding questions with an answer for low cognitive verbs, application or judgement questions for higher',
            'ones, a practical task with an observation checklist for psychomotor verbs, a scenario with expected behaviour for',
            'affective verbs. One or two items per sub-competency.',
            'For each item: the competency key, the question as the learner sees it, the answer (or expected performance) and the',
            'marking criteria. Markdown, no headings. Write in ' . $language . '.',
            'Answer with a JSON object only: {"items": [{"competency": "<key>", "question": "…", "answer": "…", "marking": "…"}]}',
        ]);
        $keys = array_keys($byKey);
        $response = $this->client->run(
            new AiRequest('exam.draft_items', self::CATEGORY, $prompt, $system, 'Exams', $id),
            function (string $answer) use ($keys): ?string {
                $data = JsonAnswer::decode($answer);
                if (!is_array($data['items'] ?? null) || $data['items'] === []) {
                    return 'no items';
                }
                foreach ($data['items'] as $item) {
                    if (!is_array($item) || !in_array($item['competency'] ?? null, $keys, true)) {
                        return 'an item for a competency that was not asked for';
                    }
                    foreach (['question', 'answer', 'marking'] as $part) {
                        if (!is_string($item[$part] ?? null) || trim($item[$part]) === '') {
                            return "an item without {$part}";
                        }
                    }
                }

                return null;
            },
        );
        $items = [];
        foreach ((array)(JsonAnswer::decode($response->text)['items'] ?? []) as $item) {
            $competency = $byKey[$item['competency']];
            $items[] = [
                'competency_id' => (int)$competency->id,
                'competency' => (string)$competency->text,
                'question' => (string)$item['question'],
                'answer' => (string)$item['answer'],
                'marking' => (string)$item['marking'],
            ];
        }

        return ['items' => $items, 'run_id' => $response->runId];
    }

    /**
     * @param \App\Model\Entity\Competency $competency Competency with its verb
     * @return string
     */
    private function domain(Competency $competency): string
    {
        return (string)($competency->verb?->get('verb_domain')?->get('key') ?? 'none');
    }

    /**
     * @param \App\Model\Entity\Competency $competency Competency with its verb
     * @return string
     */
    private function level(Competency $competency): string
    {
        $verb = $competency->verb;
        if ($verb?->get('rank')) {
            return ', rank ' . $verb->get('rank') . ' of 6';
        }

        return $verb?->get('complexity') ? ', ' . $verb->get('complexity') . ' complexity' : '';
    }

    /**
     * @param \Cake\Datasource\EntityInterface $lookup Strategy or method
     * @return string "strategy › method", or the strategy's name
     */
    private function strategyName(EntityInterface $lookup): string
    {
        $parent = $lookup->get('parent_lookup');

        return ($parent ? $parent->get('name') . ' › ' : '') . $lookup->get('name');
    }
}
