<?php
declare(strict_types=1);

namespace App\Service\Curricula;

use App\Ai\AiClient;
use App\Ai\AiRequest;
use App\Ai\JsonAnswer;
use App\Model\Entity\Curriculum;
use App\Model\Entity\CurriculumItem;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * AI for curricula (category `analysis`): draft a qualification process from a competency table.
 * For each row of the table, whether recruitment (a staffing process), external training or an
 * in-house course should provide it, which existing one if any, and the gaps that remain; with
 * an outline of groups built from the existing ones. Nothing is written: the outline fills the
 * editor.
 *
 * What each existing staffing process, external training and course gives is worked out in code
 * (App\Service\Curricula\Coverage, as if every one of them were in the outline) and sent with the
 * table, so the model chooses among facts rather than guessing them.
 */
class CurriculumAssistant
{
    use LocatorAwareTrait;

    public const CATEGORY = 'analysis';

    /**
     * Key prefix of each record type in the prompt.
     *
     * @var array<string, string>
     */
    public const PREFIXES = [
        CurriculumItem::STAFFING => 'SP',
        CurriculumItem::EXTERNAL => 'ET',
        CurriculumItem::COURSE => 'CO',
    ];

    /**
     * @param \App\Ai\AiClient $client Gateway
     */
    public function __construct(private readonly AiClient $client)
    {
    }

    /**
     * Whether the draft is offered.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->client->isOffered(self::CATEGORY, 'Curricula');
    }

    /**
     * @param int $tableId Competency table
     * @param string $language Language to write in (English name)
     * @param int|null $id Curriculum being edited
     * @return array{rows: list<array<string, mixed>>, recommendations: list<array<string, mixed>>, notes: string, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function draftQualification(int $tableId, string $language, ?int $id = null): array
    {
        $table = $this->fetchTable('CompetencyTables')->get($tableId);
        $records = [];
        $items = [];
        foreach (self::PREFIXES as $type => $prefix) {
            $alias = CurriculumItem::RECORDS[$type][1];
            $query = $this->fetchTable($alias)->find()->where([$alias . '.active' => true])->orderByAsc($alias . '.title');
            foreach ($query->all() as $record) {
                $records[$prefix . $record->get('id')] = ['type' => $type, 'record' => $record];
                $items[] = new CurriculumItem(['type' => $type, CurriculumItem::RECORDS[$type][0] => (int)$record->get('id')]);
            }
        }
        $all = new Curriculum(['competency_table_id' => $tableId, 'curriculum_items' => $items]);
        $rows = (new Coverage($all))->rows();

        $rowLines = [];
        $gives = [];
        foreach ($rows as $i => $row) {
            $rowLines[] = sprintf(
                'R%d | %s | %s | requires %s',
                $i + 1,
                $row['competency']->text,
                (string)($row['competency']->verb?->get('verb_domain')?->get('key') ?? 'none'),
                $row['required'],
            );
            foreach ($row['sources'] as $source) {
                $key = $this->key($source['item']);
                $codes = array_map(fn(string $code) => $code === '' ? 'no environment' : $code, $source['codes']);
                $gives[$key][] = sprintf('R%d at %s%s', $i + 1, implode('/', $codes), $row['asked'] > 1 ? " ({$source['count']} of {$row['asked']})" : '');
            }
        }
        $recordLines = [];
        foreach ($records as $key => ['type' => $type, 'record' => $record]) {
            $recordLines[] = sprintf(
                '%s | %s | %s | gives: %s',
                $key,
                $type,
                $type === CurriculumItem::COURSE ? $record->get('code') . ' ' . $record->get('title') : $record->get('title'),
                isset($gives[$key]) ? implode(', ', $gives[$key]) : 'nothing in this table',
            );
        }
        $prompt = implode("\n", [
            'Competency table: ' . $table->get('title') . ($table->get('job') ? ' (' . $table->get('job') . ')' : ''),
            'Description: ' . ($table->get('description') ?: '(none)'),
            '',
            'Rows (row | competency | verb domain | required environment):',
            $rowLines ? implode("\n", $rowLines) : '(none)',
            '',
            'Existing staffing processes, external training and courses (id | type | title | rows they give, at which environment):',
            $recordLines ? implode("\n", $recordLines) : '(none)',
        ]);
        $system = implode("\n", [
            'You draft a qualification process: how people come to have every competency of a job\'s competency table.',
            'For each row, choose what should provide it: "staffing" (required when people are hired or chosen, for competencies',
            'they bring), "external" (training bought from a provider) or "course" (an in-house course), and the existing one that',
            'gives it, by id, if one does; null if none does yet (a gap). Prefer what already gives the row at the required',
            'environment. A row requiring N needs nothing: leave it out. Give a reason for each row, one short sentence.',
            'Then propose an outline: a few groups (stages such as recruitment, initial training, on the job), each listing existing',
            'ones by id, in order; use only those you chose. Add one or two sentences of notes on the gaps.',
            'Write group titles, reasons and notes in ' . $language . '.',
            'Answer with a JSON object only: {"rows": [{"row": <number>, "provider": "staffing"|"external"|"course",'
                . ' "record": "<id>" or null, "reason": "…"}], "groups": [{"title": "…", "items": ["<id>"]}], "notes": "…"}',
        ]);
        $count = count($rows);
        $keys = array_keys($records);
        $kinds = [CurriculumItem::STAFFING => 'staffing', CurriculumItem::EXTERNAL => 'external', CurriculumItem::COURSE => 'course'];
        $response = $this->client->run(
            new AiRequest('curriculum.qualification', self::CATEGORY, $prompt, $system, 'Curricula', $id),
            function (string $answer) use ($count, $keys, $records, $kinds): ?string {
                $data = JsonAnswer::decode($answer);
                if ($data === null || !is_array($data['rows'] ?? null) || !is_array($data['groups'] ?? null)) {
                    return 'not the expected JSON';
                }
                foreach ($data['rows'] as $row) {
                    if (!is_array($row) || !is_int($row['row'] ?? null) || $row['row'] < 1 || $row['row'] > $count) {
                        return 'a row number that is not in the table';
                    }
                    if (!in_array($row['provider'] ?? null, $kinds, true)) {
                        return 'an unknown provider';
                    }
                    $record = $row['record'] ?? null;
                    if ($record !== null && (!in_array($record, $keys, true) || $kinds[$records[$record]['type']] !== $row['provider'])) {
                        return 'a record that was not given, or of another type';
                    }
                }
                foreach ($data['groups'] as $group) {
                    if (!is_array($group) || !is_string($group['title'] ?? null) || trim($group['title']) === '' || !is_array($group['items'] ?? null)) {
                        return 'a group without a title or items';
                    }
                    if (array_diff($group['items'], $keys)) {
                        return 'an outline item that was not given';
                    }
                }

                return null;
            },
        );
        $data = (array)JsonAnswer::decode($response->text);

        $label = function (string $key) use ($records): string {
            $record = $records[$key]['record'];

            return $records[$key]['type'] === CurriculumItem::COURSE ? $record->get('code') . ' – ' . $record->get('title') : (string)$record->get('title');
        };
        $outline = [];
        foreach ((array)$data['groups'] as $group) {
            $outline[] = ['type' => CurriculumItem::GROUP, 'title' => trim((string)$group['title'])];
            foreach (array_unique((array)$group['items']) as $key) {
                $type = $records[$key]['type'];
                $outline[] = ['type' => $type, 'id' => (int)$records[$key]['record']->get('id'), 'label' => $label($key)];
            }
        }
        $names = CurriculumItem::typeNames();
        $types = array_flip($kinds);
        $recommendations = [];
        foreach ((array)$data['rows'] as $answer) {
            $row = $rows[$answer['row'] - 1];
            $key = $answer['record'] ?? null;
            $reaches = null;
            if ($key !== null) {
                foreach ($row['sources'] as $source) {
                    if ($this->key($source['item']) === $key) {
                        $reaches = $source['codes'];
                    }
                }
            }
            $recommendations[] = [
                'row' => (int)$answer['row'],
                'competency' => $row['competency']->text,
                'required' => $row['required'],
                'provider' => $names[$types[$answer['provider']]],
                'record' => $key !== null ? $label($key) : null,
                'reaches' => $reaches === null ? [] : array_values(array_filter($reaches, fn($code) => $code !== '')),
                'reason' => trim((string)($answer['reason'] ?? '')),
            ];
        }
        usort($recommendations, fn($a, $b) => $a['row'] <=> $b['row']);

        return [
            'rows' => $outline,
            'recommendations' => $recommendations,
            'notes' => trim((string)($data['notes'] ?? '')),
            'run_id' => $response->runId,
        ];
    }

    /**
     * @param \App\Model\Entity\CurriculumItem $item Outline item
     * @return string
     */
    private function key(CurriculumItem $item): string
    {
        return self::PREFIXES[$item->type] . $item->recordId();
    }
}
