<?php
declare(strict_types=1);

namespace App\Service\Courses;

use App\Ai\AiClient;
use App\Ai\AiRequest;
use App\Ai\JsonAnswer;
use App\Model\Entity\Competency;
use App\Model\Entity\Course;
use App\Model\Entity\CourseOutlineItem;
use App\Model\Table\CompetenciesTable;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * AI for courses. Drafting (category `drafting`): propose an outline, draft the course texts.
 * Analysis (category `analysis`): the timeframe check and the alignment check. Every answer is a
 * proposal for a person to read; code checks it names only the records it was given.
 */
class CourseAssistant
{
    use LocatorAwareTrait;

    public const DRAFTING = 'drafting';
    public const ANALYSIS = 'analysis';

    /**
     * The options the timeframe check may propose, after the paper.
     */
    public const TIMEFRAME_OPTIONS = ['drop', 'move', 'lower', 'lengthen'];

    /**
     * Severity of an alignment finding.
     */
    public const SEVERITIES = ['ok', 'warning', 'problem'];

    /**
     * @param \App\Ai\AiClient $client Gateway
     */
    public function __construct(private readonly AiClient $client)
    {
    }

    /**
     * @param string $category drafting or analysis
     * @return bool
     */
    public function isEnabled(string $category): bool
    {
        return $this->client->isOffered($category, 'Courses');
    }

    /**
     * Group learning objects into modules, ordered by prerequisite, with existing activities that
     * teach them, and a schedule built from delivery times.
     *
     * @param list<int> $objectIds Learning objects to organize
     * @param int|null $minutes Planned duration
     * @param string $language Language to write in (English name)
     * @param int|null $id Course id
     * @return array{rows: list<array<string, mixed>>, schedule: string, notes: string, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function proposeOutline(array $objectIds, ?int $minutes, string $language, ?int $id = null): array
    {
        $objects = $this->fetchTable('LearningObjects')->find()
            ->contain(['Competencies' => ['Verbs' => ['VerbDomains']]])
            ->where(['LearningObjects.id IN' => $objectIds ?: [0]])
            ->all()->indexBy('id')->toArray();
        $activities = $this->fetchTable('LearningActivities')->find()
            ->contain(['PerformanceEnvironments', 'LearningActivityObjects'])
            ->where(['LearningActivities.active' => true])
            ->innerJoinWith('LearningActivityObjects', fn($q) => $q->where(['LearningActivityObjects.learning_object_id IN' => array_keys($objects) ?: [0]]))
            ->distinct(['LearningActivities.id'])
            ->orderByAsc('LearningActivities.title')
            ->all()->indexBy('id')->toArray();

        $lines = [];
        foreach ($objects as $objectId => $object) {
            $competency = $object->get('competency');
            $lines[] = sprintf(
                'LO%d | %s | %s | %s',
                $objectId,
                $object->get('title'),
                $competency instanceof Competency ? implode(' > ', $this->competencies()->pathTexts((int)$competency->id)) : '',
                $competency instanceof Competency ? $this->describe($competency) : '',
            );
        }
        $activityLines = [];
        foreach ($activities as $activityId => $activity) {
            $covers = array_map(fn($l) => 'LO' . $l->get('learning_object_id'), (array)$activity->get('learning_activity_objects'));
            $activityLines[] = sprintf(
                'LA%d | %s | environment %s | %s | covers %s',
                $activityId,
                $activity->get('title'),
                $activity->get('performance_environment')?->get('code') ?? '(none)',
                $activity->get('delivery_minutes') !== null ? $activity->get('delivery_minutes') . ' min' : 'time not set',
                implode(', ', $covers),
            );
        }
        $prompt = implode("\n", [
            'Planned duration: ' . ($minutes !== null ? $minutes . ' minutes' : '(not set)'),
            '',
            'Learning objects (id | title | competency path | sub-competency):',
            implode("\n", $lines),
            '',
            'Existing learning activities that teach some of them (id | title | environment | delivery time | learning objects covered):',
            $activityLines ? implode("\n", $activityLines) : '(none)',
        ]);
        $system = implode("\n", [
            'You propose the outline of a competency-based course. Group the learning objects into a few modules (groups) that follow',
            'the competency hierarchy, ordered so that what a learning object needs comes before it (knowledge before skill, lower',
            'verbs before higher ones). In each group, place existing activities with the learning objects they cover beneath them,',
            'and learning objects no activity covers directly in the group. Use every learning object at least once. Use only the',
            'ids given. Then write a schedule in Markdown (a table of group, activity and time) built from the delivery times, and',
            'one or two sentences of notes (what is missing, such as learning objects no activity teaches).',
            'Write group titles, the schedule and the notes in ' . $language . '.',
            'Answer with a JSON object only: {"groups": [{"title": "…", "items": [{"activity": "LA<id>", "objects": ["LO<id>"]},'
                . ' {"object": "LO<id>"}]}], "schedule": "…", "notes": "…"}',
        ]);
        $objectKeys = array_map(fn($k) => 'LO' . $k, array_keys($objects));
        $activityKeys = array_map(fn($k) => 'LA' . $k, array_keys($activities));
        $response = $this->client->run(
            new AiRequest('course.outline', self::DRAFTING, $prompt, $system, 'Courses', $id),
            function (string $answer) use ($objectKeys, $activityKeys): ?string {
                $data = JsonAnswer::decode($answer);
                if (!is_array($data['groups'] ?? null) || $data['groups'] === []) {
                    return 'no groups';
                }
                foreach ($data['groups'] as $group) {
                    if (!is_array($group) || !is_string($group['title'] ?? null) || trim($group['title']) === '' || !is_array($group['items'] ?? null)) {
                        return 'a group without a title or items';
                    }
                    foreach ($group['items'] as $item) {
                        if (!is_array($item)) {
                            return 'an item that is not an object';
                        }
                        if (isset($item['activity'])) {
                            if (!in_array($item['activity'], $activityKeys, true)) {
                                return 'an activity that was not given';
                            }
                            if (array_diff((array)($item['objects'] ?? []), $objectKeys)) {
                                return 'a learning object that was not given';
                            }
                        } elseif (!in_array($item['object'] ?? null, $objectKeys, true)) {
                            return 'a learning object that was not given';
                        }
                    }
                }

                return null;
            },
        );
        $data = (array)JsonAnswer::decode($response->text);
        $label = fn($record) => ['label' => (string)$record->get('title')];
        $rows = [];
        foreach ((array)$data['groups'] as $group) {
            $rows[] = ['type' => CourseOutlineItem::GROUP, 'depth' => 0, 'title' => trim((string)$group['title'])];
            foreach ((array)$group['items'] as $item) {
                if (isset($item['activity'])) {
                    $activity = $activities[(int)substr((string)$item['activity'], 2)];
                    $rows[] = ['type' => CourseOutlineItem::ACTIVITY, 'depth' => 1, 'learning_activity_id' => (int)$activity->get('id')] + $label($activity);
                    foreach ((array)($item['objects'] ?? []) as $key) {
                        $object = $objects[(int)substr((string)$key, 2)];
                        $rows[] = ['type' => CourseOutlineItem::OBJECT, 'depth' => 2, 'learning_object_id' => (int)$object->get('id')] + $label($object);
                    }
                } else {
                    $object = $objects[(int)substr((string)$item['object'], 2)];
                    $rows[] = ['type' => CourseOutlineItem::OBJECT, 'depth' => 1, 'learning_object_id' => (int)$object->get('id')] + $label($object);
                }
            }
        }

        return [
            'rows' => $rows,
            'schedule' => trim((string)($data['schedule'] ?? '')),
            'notes' => trim((string)($data['notes'] ?? '')),
            'run_id' => $response->runId,
        ];
    }

    /**
     * Draft the introduction, summary and course standards from the outline.
     *
     * @param string $title Course title
     * @param \App\Service\Courses\CourseOutline $outline Outline, with its records loaded
     * @param list<int> $examIds The course's exams
     * @param string $language Language to write in (English name)
     * @param int|null $id Course id
     * @return array{fields: array<string, string>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function draftTexts(string $title, CourseOutline $outline, array $examIds, string $language, ?int $id = null): array
    {
        $time = $outline->deliveryTime();
        $exams = '';
        if ($examIds && $this->client->maySend(self::DRAFTING, 'Exams')) {
            $titles = $this->fetchTable('Exams')->find('list')->where(['Exams.id IN' => $examIds])->toArray();
            $exams = implode('; ', $titles);
        }
        $prompt = implode("\n", [
            'Course title: ' . ($title !== '' ? $title : '(none yet)'),
            sprintf(
                'Delivery time of the activities: %d minutes%s',
                $time['minutes'],
                $time['unknown'] ? sprintf(' (%d activities without a time)', $time['unknown']) : '',
            ),
            sprintf('Exams: %d%s', count($examIds), $exams !== '' ? ' (' . $exams . ')' : ''),
            '',
            'Outline:',
            $this->outlineText($outline),
        ]);
        $system = implode("\n", [
            'You draft the texts of a competency-based course from its outline:',
            '- introduction: what the course is about and who it is for (for learners);',
            '- summary: what learners will be able to do at the end, one item per sub-competency group, using the verbs given;',
            '- course_standards: for learners: prerequisites, how they pass (exams and practical assessment), the number of exams,',
            '  and the ratio of theory to practice worked out from the activities\' environments and times (A or X is theory; S, O',
            '  and P are practice).',
            'Markdown, short, no title line, no invented facts (no dates, places or bodies that are not given). Write in ' . $language . '.',
            'Answer with a JSON object only: {"introduction": "…", "summary": "…", "course_standards": "…"}',
        ]);
        $keys = ['introduction', 'summary', 'course_standards'];
        $response = $this->client->run(
            new AiRequest('course.texts', self::DRAFTING, $prompt, $system, 'Courses', $id),
            function (string $answer) use ($keys): ?string {
                $data = JsonAnswer::decode($answer);
                foreach ($keys as $key) {
                    if (!is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                        return "field {$key} missing";
                    }
                }

                return null;
            },
        );
        $data = (array)JsonAnswer::decode($response->text);

        return ['fields' => array_map('strval', array_intersect_key($data, array_flip($keys))), 'run_id' => $response->runId];
    }

    /**
     * Whether the outline fits the planned duration and, when it does not, by how much and the
     * options with their effect. The numbers are worked out here; only the options come from a
     * model, and only when there is something to fix.
     *
     * @param \App\Model\Entity\Course $course Course
     * @param \App\Service\Courses\CourseOutline $outline Its outline, with records loaded
     * @param string $language Language to write in (English name)
     * @return array{status: string, planned: int|null, delivered: int, unknown: int, excess: int, options: list<array<string, mixed>>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function checkTimeframe(Course $course, CourseOutline $outline, string $language): array
    {
        $time = $outline->deliveryTime();
        $planned = $course->duration_minutes;
        $result = [
            'status' => 'fits',
            'planned' => $planned,
            'delivered' => $time['minutes'],
            'unknown' => $time['unknown'],
            'excess' => $planned === null ? 0 : max(0, $time['minutes'] - $planned),
            'options' => [],
            'run_id' => null,
        ];
        if ($planned === null) {
            return ['status' => 'no_duration'] + $result;
        }
        if ($result['excess'] === 0) {
            return $result;
        }
        $competencies = $outline->competencies();
        $keys = array_map(fn($c) => (string)$c['competency']->key, $competencies);
        $prompt = implode("\n", [
            sprintf(
                'Planned duration: %d minutes. Delivery time of the activities: %d minutes. Over by %d minutes.',
                $planned,
                $time['minutes'],
                $result['excess'],
            ),
            '',
            'Outline:',
            $this->outlineText($outline),
            '',
            'Sub-competencies taught (key | statement | domain | environments of the activities that teach it):',
            implode("\n", array_map(fn($c) => sprintf(
                '%s | %s | %s | %s',
                $c['competency']->key,
                $c['competency']->text,
                $this->describe($c['competency']),
                $c['environments'] ? implode(', ', $c['environments']) : '(no activity)',
            ), $competencies)),
        ]);
        $system = implode("\n", [
            'You check the timeframe of a competency-based course. The competencies do not fit the planned duration. Propose two to',
            'five options, each of one kind: "drop" non-essential competencies; "move" some to recruitment (hire people who already',
            'have them) or to a prerequisite course; "lower" a verb or a performance environment (for example S to A) where the job',
            'allows it; "lengthen" the course. For each: the kind, the sub-competency keys concerned (none for lengthen), the',
            'minutes it would save or add, and one or two sentences on its effect on what graduates can do.',
            'Write in ' . $language . '.',
            'Answer with a JSON object only: {"options": [{"kind": "drop|move|lower|lengthen", "competencies": ["<key>"],'
                . ' "minutes": <number>, "effect": "…"}]}',
        ]);
        $response = $this->client->run(
            new AiRequest('course.timeframe', self::ANALYSIS, $prompt, $system, 'Courses', $course->id),
            function (string $answer) use ($keys): ?string {
                $data = JsonAnswer::decode($answer);
                if (!is_array($data['options'] ?? null) || $data['options'] === []) {
                    return 'no options';
                }
                foreach ($data['options'] as $option) {
                    if (!is_array($option) || !in_array($option['kind'] ?? null, self::TIMEFRAME_OPTIONS, true)) {
                        return 'an option of an unknown kind';
                    }
                    if (array_diff((array)($option['competencies'] ?? []), $keys)) {
                        return 'a competency the course does not teach';
                    }
                    if (!is_int($option['minutes'] ?? null) || $option['minutes'] < 0) {
                        return 'minutes that are not a number';
                    }
                    if (!is_string($option['effect'] ?? null) || trim($option['effect']) === '') {
                        return 'an option without its effect';
                    }
                }

                return null;
            },
        );
        $byKey = [];
        foreach ($competencies as $c) {
            $byKey[(string)$c['competency']->key] = (string)$c['competency']->text;
        }
        foreach ((array)(JsonAnswer::decode($response->text)['options'] ?? []) as $option) {
            $result['options'][] = [
                'kind' => (string)$option['kind'],
                'competencies' => array_values(array_map(fn($k) => $byKey[$k], (array)($option['competencies'] ?? []))),
                'minutes' => (int)$option['minutes'],
                'effect' => trim((string)$option['effect']),
            ];
        }
        $result['status'] = 'over';
        $result['run_id'] = $response->runId;

        return $result;
    }

    /**
     * Whether the course teaches and assesses each sub-competency at the level of its verb and
     * environment: an "Operate" taught only by lecture, or an "Evaluate" assessed by recall, is
     * flagged.
     *
     * @param \App\Model\Entity\Course $course Course, with its exams and their competencies
     * @param \App\Service\Courses\CourseOutline $outline Its outline, with records loaded
     * @param string $language Language to write in (English name)
     * @return array{findings: list<array<string, mixed>>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function checkAlignment(Course $course, CourseOutline $outline, string $language): array
    {
        $competencies = $outline->competencies();
        if ($competencies === []) {
            return ['findings' => [], 'run_id' => null];
        }
        $activityIds = array_values(array_filter(array_map(fn($i) => $i->learning_activity_id, $outline->items())));
        $strategies = [];
        if ($activityIds) {
            $found = $this->fetchTable('LearningActivities')->find()
                ->contain(['Strategies' => ['ParentLookups']])
                ->where(['LearningActivities.id IN' => $activityIds])
                ->all();
            foreach ($found as $activity) {
                $strategies[$activity->get('id')] = array_map(
                    fn($s) => ($s->get('parent_lookup') ? $s->get('parent_lookup')->get('name') . ' › ' : '') . $s->get('name'),
                    (array)$activity->get('strategies'),
                );
            }
        }
        $sendExams = $this->client->maySend(self::ANALYSIS, 'Exams');
        $examLines = [];
        foreach ((array)$course->get('course_exams') as $link) {
            $exam = $link->get('exam');
            if ($exam === null) {
                continue;
            }
            $assesses = array_map(fn($c) => (string)$c->key, (array)$exam->get('competencies'));
            $examLines[] = sprintf('- assesses %s', $assesses ? implode(', ', $assesses) : '(not stated)')
                . ($sendExams ? "\n" . mb_substr((string)$exam->get('learner_copy'), 0, 4000) : '');
        }
        $lines = [];
        $keys = [];
        foreach ($competencies as $c) {
            $keys[] = (string)$c['competency']->key;
            $lines[] = sprintf(
                '%s | %s | %s | taught in environments: %s',
                $c['competency']->key,
                $c['competency']->text,
                $this->describe($c['competency']),
                $c['environments'] ? implode(', ', $c['environments']) : '(no activity)',
            );
        }
        $activities = [];
        foreach ($outline->items() as $item) {
            $activity = $item->type === CourseOutlineItem::ACTIVITY ? $item->get('learning_activity') : null;
            if ($activity === null) {
                continue;
            }
            $activities[] = sprintf(
                '- %s (environment %s, %s): strategies %s; aim: %s',
                $activity->get('title'),
                $activity->get('performance_environment')?->get('code') ?? 'none',
                $activity->get('delivery_minutes') !== null ? $activity->get('delivery_minutes') . ' min' : 'time not set',
                implode('; ', $strategies[$activity->id] ?? []) ?: 'none',
                mb_substr(trim((string)$activity->get('aim')), 0, 600),
            );
        }
        $prompt = implode("\n", [
            'Sub-competencies (key | statement | domain | environments):',
            implode("\n", $lines),
            '',
            'Learning activities:',
            $activities ? implode("\n", $activities) : '(none)',
            '',
            'Exams' . ($sendExams ? '' : ' (their text may not be sent; only what they assess)') . ':',
            $examLines ? implode("\n", $examLines) : '(none)',
        ]);
        $system = implode("\n", [
            'You check the alignment of a competency-based course: is each sub-competency taught and assessed at the level of its',
            'verb and in its environment? Flag a psychomotor verb taught only by lecture, an activity in a lower environment than the',
            'verb calls for, a high cognitive verb (analyse, evaluate) assessed only by recall, or a sub-competency no exam assesses.',
            'One finding per sub-competency: severity "ok", "warning" or "problem", the finding in one sentence, and a suggestion',
            '(empty when ok). Write in ' . $language . '.',
            'Answer with a JSON object only: {"findings": [{"competency": "<key>", "severity": "ok|warning|problem", "finding": "…", "suggestion": "…"}]}',
        ]);
        $response = $this->client->run(
            new AiRequest('course.alignment', self::ANALYSIS, $prompt, $system, 'Courses', $course->id),
            function (string $answer) use ($keys): ?string {
                $data = JsonAnswer::decode($answer);
                if (!is_array($data['findings'] ?? null) || $data['findings'] === []) {
                    return 'no findings';
                }
                foreach ($data['findings'] as $finding) {
                    if (!is_array($finding) || !in_array($finding['competency'] ?? null, $keys, true)) {
                        return 'a finding for a competency the course does not teach';
                    }
                    if (!in_array($finding['severity'] ?? null, self::SEVERITIES, true)) {
                        return 'an unknown severity';
                    }
                    if (!is_string($finding['finding'] ?? null) || trim($finding['finding']) === '') {
                        return 'a finding without text';
                    }
                }

                return null;
            },
        );
        $byKey = [];
        foreach ($competencies as $c) {
            $byKey[(string)$c['competency']->key] = $c['competency'];
        }
        $findings = [];
        foreach ((array)(JsonAnswer::decode($response->text)['findings'] ?? []) as $finding) {
            $competency = $byKey[$finding['competency']];
            $findings[] = [
                'competency_id' => (int)$competency->id,
                'competency' => (string)$competency->text,
                'severity' => (string)$finding['severity'],
                'finding' => trim((string)$finding['finding']),
                'suggestion' => trim((string)($finding['suggestion'] ?? '')),
            ];
        }

        return ['findings' => $findings, 'run_id' => $response->runId];
    }

    /**
     * The outline as indented lines for a prompt.
     *
     * @param \App\Service\Courses\CourseOutline $outline Outline
     * @return string
     */
    private function outlineText(CourseOutline $outline): string
    {
        $lines = [];
        foreach ($outline->items() as $item) {
            $indent = str_repeat('  ', $item->depth);
            if ($item->type === CourseOutlineItem::GROUP) {
                $lines[] = $indent . 'Group: ' . $item->title;
            } elseif ($item->type === CourseOutlineItem::ACTIVITY) {
                $activity = $item->get('learning_activity');
                $lines[] = sprintf(
                    '%sActivity: %s (environment %s, %s)',
                    $indent,
                    $activity?->get('title') ?? '?',
                    $activity?->get('performance_environment')?->get('code') ?? 'none',
                    $activity?->get('delivery_minutes') !== null ? $activity->get('delivery_minutes') . ' min' : 'time not set',
                );
            } else {
                $object = $item->get('learning_object');
                $competency = $object?->get('competency');
                $lines[] = sprintf(
                    '%sLearning object: %s%s',
                    $indent,
                    $object?->get('title') ?? '?',
                    $competency instanceof Competency ? ' — ' . $competency->text . ' (' . $this->describe($competency) . ')' : '',
                );
            }
        }

        return $lines ? implode("\n", $lines) : '(empty)';
    }

    /**
     * A sub-competency's verb domain and level, for a prompt.
     *
     * @param \App\Model\Entity\Competency $competency Competency with its verb (and domain)
     * @return string
     */
    private function describe(Competency $competency): string
    {
        $verb = $competency->verb;
        $domain = (string)($verb?->get('verb_domain')?->get('key') ?? 'none');
        if ($verb?->get('rank')) {
            return $domain . ', rank ' . $verb->get('rank') . ' of 6';
        }

        return $domain . ($verb?->get('complexity') ? ', ' . $verb->get('complexity') . ' complexity' : '');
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
