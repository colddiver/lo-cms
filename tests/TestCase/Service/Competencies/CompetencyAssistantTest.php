<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Competencies;

use App\Ai\AiClient;
use App\Ai\AiRefusedException;
use App\Ai\AiSettings;
use App\Ai\AiUnavailableException;
use App\Ai\Provider\FixtureProvider;
use App\Service\Competencies\CompetencyAssistant;
use App\Service\Competencies\EnvironmentGuideline;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\SeededTestCase;

class CompetencyAssistantTest extends SeededTestCase
{
    private CompetencyAssistant $assistant;

    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
        $this->assistant = new CompetencyAssistant(new AiClient(new AiSettings([], [
            'AI_CONNECTION_1_TYPE' => 'fixture', 'AI_CONNECTION_1_MODEL' => 'recorded', 'AI_CATEGORY_ANALYSIS' => '1',
        ])));
    }

    private function verb(string $key): int
    {
        return (int)$this->fetchTable('Verbs')->find()->where(['key' => $key])->firstOrFail()->get('id');
    }

    public function testOffWithoutAConnection(): void
    {
        $off = new CompetencyAssistant(new AiClient(new AiSettings([], [])));
        $this->assertFalse($off->isEnabled());
        $this->expectException(AiUnavailableException::class);
        $off->checkStatement([], $this->verb('c-list'), 'the classes of fire');
    }

    public function testStatementCheckReturnsIssuesAndASuggestion(): void
    {
        $this->assertTrue($this->assistant->isEnabled());
        FixtureProvider::queue('competency.statement_check', "```json\n" . json_encode([
            'verdict' => 'revise',
            'issues' => ['Two competencies joined by "and".'],
            'suggestion' => ['verb' => 'p-operate', 'body' => 'a portable fire extinguisher'],
        ]) . "\n```");
        $result = $this->assistant->checkStatement(['Workplace safety'], $this->verb('c-describe'), 'how to use and maintain an extinguisher');
        $this->assertSame('revise', $result['verdict']);
        $this->assertSame(['Two competencies joined by "and".'], $result['issues']);
        $this->assertSame('Operate', $result['suggestion']['verb_name']);
        $this->assertSame($this->verb('p-operate'), $result['suggestion']['verb_id']);
        $this->assertNotNull($result['run_id']);
        $sent = FixtureProvider::$received[0];
        $this->assertStringContainsString('Statement as displayed: Describe how to use and maintain an extinguisher', $sent->prompt);
        $this->assertSame('Competencies', $sent->recordSource);
    }

    public function testStatementCheckRefusesAnInventedVerb(): void
    {
        FixtureProvider::queue('competency.statement_check', json_encode(['verdict' => 'revise', 'issues' => [], 'suggestion' => ['verb' => 'c-imagine', 'body' => null]]));
        $this->expectException(AiRefusedException::class);
        $this->assistant->checkStatement([], $this->verb('c-list'), 'the classes of fire');
    }

    public function testEnvironmentCheck(): void
    {
        (new ReferenceDataset())->load();
        $table = $this->fetchTable('CompetencyTables')->find()->contain(['CompetencyTableItems' => ['Competencies' => ['Verbs' => ['VerbDomains']], 'PerformanceEnvironments']])
            ->where(['key' => 'employee'])->firstOrFail();
        $rows = array_map(fn($item) => ['competency' => $item->competency, 'code' => $item->performance_environment->code], $table->competency_table_items);
        FixtureProvider::queue('competency_table.environment_check', json_encode(['rows' => [
            ['row' => 3, 'problem' => 'Operating needs practice.', 'suggested' => 'S', 'reason' => 'A psychomotor skill.'],
        ]]));
        $result = $this->assistant->checkEnvironments($table, $rows);
        $this->assertSame([['row' => 3, 'problem' => 'Operating needs practice.', 'suggested' => 'S', 'reason' => 'A psychomotor skill.']], $result['rows']);
        $this->assertStringContainsString('3 | psychomotor | A | Operate a portable fire extinguisher', FixtureProvider::$received[0]->prompt);

        FixtureProvider::queue('competency_table.environment_check', json_encode(['rows' => [['row' => 99, 'problem' => '', 'suggested' => 'S', 'reason' => '']]]));
        try {
            $this->assistant->checkEnvironments($table, $rows);
            $this->fail('A row that does not exist must be refused');
        } catch (AiRefusedException) {
        }
        FixtureProvider::queue('competency_table.environment_check', json_encode(['rows' => [['row' => 1, 'problem' => '', 'suggested' => 'Z', 'reason' => '']]]));
        $this->expectException(AiRefusedException::class);
        $this->assistant->checkEnvironments($table, $rows);
    }

    public function testGuideline(): void
    {
        $this->assertNull(EnvironmentGuideline::check('cognitive', 'A'));
        $this->assertNotNull(EnvironmentGuideline::check('cognitive', 'O'));
        $this->assertNotNull(EnvironmentGuideline::check('psychomotor', 'A'));
        $this->assertNull(EnvironmentGuideline::check('psychomotor', 'P'));
        $this->assertNull(EnvironmentGuideline::check('affective', 'O'));
        $this->assertNull(EnvironmentGuideline::check('cognitive', 'N'));
        $this->assertNull(EnvironmentGuideline::check('cognitive', 'Q'));
        $this->assertNull(EnvironmentGuideline::check(null, 'O'));
    }
}
