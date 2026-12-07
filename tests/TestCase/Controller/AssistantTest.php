<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Ai\Provider\FixtureProvider;
use App\Service\Assistant\Assistant;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\IntegrationCase;
use RuntimeException;

/**
 * The assistant: the panel, the tool loop, what the tools let each person read, and the limits.
 * Answers come from the fixture provider (one queued turn per model call).
 */
class AssistantTest extends IntegrationCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        FixtureProvider::reset();
    }

    protected function tearDown(): void
    {
        foreach (['AI_CONNECTION_1_TYPE', 'AI_CONNECTION_1_MODEL', 'AI_CATEGORY_ASSISTANT'] as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    private function enableAi(): void
    {
        putenv('AI_CONNECTION_1_TYPE=fixture');
        putenv('AI_CONNECTION_1_MODEL=recorded');
        putenv('AI_CATEGORY_ASSISTANT=1');
    }

    /**
     * @param array<array{0: string, 1?: array<string, mixed>}> $calls Tool calls: name, input
     */
    private function turn(string $text, array $calls = []): void
    {
        FixtureProvider::queue('assistant', (string)json_encode([
            'text' => $text,
            'calls' => array_map(fn($c) => ['name' => $c[0], 'input' => (object)($c[1] ?? [])], $calls),
        ]));
    }

    private function json(): array
    {
        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    /**
     * The tool results sent back in the last model call.
     *
     * @return list<array{id: string, content: string, error: bool}>
     */
    private function lastResults(): array
    {
        $transcript = end(FixtureProvider::$chats)['transcript'];
        $last = end($transcript);

        return $last['type'] === 'tool_results' ? $last['results'] : [];
    }

    private function id(string $table, array $where): int
    {
        return (int)$this->fetchTable($table)->find()->where($where)->firstOrFail()->get('id');
    }

    public function testThePanelAppearsOnlyWithTheCategoryOn(): void
    {
        $this->signIn('reader');
        $this->get('/');
        $this->assertResponseNotContains('id="assistant"');
        $this->get('/assistant');
        $this->assertResponseCode(404);

        $this->enableAi();
        $this->get('/');
        $this->assertResponseContains('id="assistant"');
        $this->assertResponseContains('assistant.js');
        $this->get('/assistant');
        $this->assertResponseOk();
        $this->assertSame([], $this->json()['conversations']);
    }

    public function testAQuestionIsAnsweredWithTools(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        $this->turn('', [['search_courseware', ['words' => 'warden']], ['read_help', ['words' => 'coverage']]]);
        $this->turn('The [Floor Fire Warden](/courses/view/1) course teaches it.');
        $this->post('/assistant/ask', ['message' => 'Which course trains wardens?', 'page_title' => 'Home', 'page_url' => '/']);
        $this->assertResponseOk();
        $data = $this->json();
        $this->assertSame(['tool', 'tool', 'assistant'], array_column(array_slice($data['messages'], 1), 'role'));
        $this->assertSame('Searched the courseware', $data['messages'][1]['text']);
        $this->assertSame('warden', $data['messages'][1]['detail']);
        $this->assertStringContainsString('<a href="/courses/view/1">Floor Fire Warden</a>', $data['messages'][3]['html']);

        // The page and the results went to the model.
        $first = FixtureProvider::$chats[0];
        $this->assertStringContainsString('(/)', $first['transcript'][0]['text']);
        $this->assertCount(7, $first['tools']);
        [$search, $help] = $this->lastResults();
        $this->assertStringContainsString('Floor Fire Warden', $search['content']);
        $this->assertStringContainsString('curricula-and-coverage', $help['content']);

        // Stored, with each model call recorded as a run.
        $conversation = $this->fetchTable('AiConversations')->find()->firstOrFail();
        $this->assertSame('Which course trains wardens?', $conversation->get('title'));
        $this->assertGreaterThan(0, $conversation->get('input_tokens'));
        $this->assertSame(2, $this->fetchTable('AiRuns')->find()->where(['task' => 'assistant', 'outcome' => 'ok'])->count());
        $this->assertSame(4, $this->fetchTable('AiMessages')->find()->count());

        // The next message continues the conversation, earlier turns sent as text.
        $this->turn('Yes.');
        $this->post('/assistant/ask', ['message' => 'Is it current?', 'conversation_id' => $conversation->get('id')]);
        $transcript = end(FixtureProvider::$chats)['transcript'];
        $this->assertSame(['user', 'assistant', 'user'], array_column($transcript, 'type'));
        $this->assertStringContainsString('Floor Fire Warden', $transcript[1]['text']);
        $this->get('/assistant/view/' . $conversation->get('id'));
        $this->assertCount(6, $this->json()['messages']);
    }

    public function testToolsReadOnlyWhatThePersonMayRead(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        $exam = $this->id('Exams', ['Exams.title' => 'Extinguishers: written test']);
        $activity = $this->id('LearningActivities', ['LearningActivities.title' => 'Extinguisher briefing']);
        $object = $this->id('LearningObjects', ['LearningObjects.title' => 'The PASS technique']);
        $this->turn('', [
            ['read_document', ['type' => 'Exams', 'id' => $exam]],
            ['read_document', ['type' => 'LearningActivities', 'id' => $activity]],
            ['read_document', ['type' => 'LearningObjects', 'id' => $object]],
            ['search_courseware', ['words' => 'extinguishers', 'type' => 'LearningActivities']],
            ['read_document', ['type' => 'Users', 'id' => 1]],
            ['delete_everything'],
        ]);
        $this->turn('Done.');
        $this->post('/assistant/ask', ['message' => 'Show me the exam.']);
        [$examResult, $activityResult, $objectResult, $search, $users, $unknown] = $this->lastResults();
        // Exams are not sent until an administrator allows it; activities are for instructors.
        $this->assertSame('Administrators do not allow Exams to be sent to the assistant.', $examResult['content']);
        $this->assertTrue($activityResult['error']);
        $this->assertSame('Not found, or you may not read it.', $activityResult['content']);
        $this->assertFalse($objectResult['error']);
        $read = json_decode($objectResult['content'], true);
        $this->assertArrayHasKey('reference_information', $read['texts']);
        $this->assertArrayNotHasKey('instructor_information', $read['texts']);
        $this->assertArrayHasKey('left_out', $read);
        $this->assertSame(0, json_decode($search['content'], true)['count']);
        $this->assertTrue($users['error']);
        $this->assertTrue($unknown['error']);
        $this->assertSame(['tool', 'tool', 'tool', 'tool', 'tool', 'tool', 'assistant'], array_column(array_slice($this->json()['messages'], 1), 'role'));
        $this->assertTrue($this->json()['messages'][1]['error']);
    }

    public function testCompetencyTablesHierarchyAndCoverage(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        $curriculum = $this->id('Curricula', ['Curricula.title' => 'Floor fire warden qualification']);
        $this->turn('', [
            ['find_competencies', ['words' => 'extinguisher']],
            ['read_competency_table'],
            ['curriculum_coverage', ['id' => $curriculum]],
            ['read_help', ['topic' => 'curricula-and-coverage']],
        ]);
        $this->turn('Done.');
        $this->post('/assistant/ask', ['message' => 'How well is the qualification covered?']);
        $results = $this->lastResults();
        foreach ($results as $result) {
            $this->assertFalse($result['error'], $result['content']);
        }
        [$found, $tables, $coverage, $help] = array_map(fn($r) => json_decode($r['content'], true), $results);
        $this->assertGreaterThan(0, $found['count']);
        $this->assertStringContainsString('›', $found['results'][0]['path']);
        $this->assertNotEmpty($tables['tables']);
        $this->assertSame('Floor fire warden qualification', $coverage['curriculum']);
        $this->assertArrayHasKey('covered', $coverage['summary']);
        $this->assertNotEmpty($coverage['rows']);
        $this->assertStringStartsWith('#', $help['text']);
    }

    public function testTheToolCallLimitIsSaid(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        $this->turn('', array_fill(0, Assistant::TOOL_CALLS + 2, ['read_help', ['words' => 'course']]));
        $this->turn('Here is what I found.');
        $this->post('/assistant/ask', ['message' => 'Everything about courses.']);
        $roles = array_count_values(array_column($this->json()['messages'], 'role'));
        $this->assertSame(Assistant::TOOL_CALLS, $roles['tool']);
        $this->assertSame(1, $roles['notice']);
        $this->assertSame(1, $roles['assistant']);
        $results = $this->lastResults();
        $this->assertTrue(end($results)['error']);
        $this->assertStringContainsString('limit of tool calls', end($results)['content']);
    }

    public function testTheStepLimitIsSaid(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        for ($i = 0; $i <= Assistant::MODEL_CALLS; $i++) {
            $this->turn('', [['read_help', ['words' => 'course']]]);
        }
        $this->post('/assistant/ask', ['message' => 'Keep looking.']);
        $messages = $this->json()['messages'];
        $this->assertSame('notice', end($messages)['role']);
        $this->assertStringContainsString('limit of ' . Assistant::MODEL_CALLS . ' steps', end($messages)['text']);
        $this->assertCount(Assistant::MODEL_CALLS, FixtureProvider::$chats);
    }

    public function testTheConversationLimitIsSaidWithoutCallingTheModel(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        $this->turn('Hello.');
        $this->post('/assistant/ask', ['message' => 'Hi']);
        $id = $this->json()['conversation']['id'];
        $this->fetchTable('AiConversations')->updateAll(['input_tokens' => Assistant::TOKENS], ['id' => $id]);
        $this->post('/assistant/ask', ['message' => 'Again', 'conversation_id' => $id]);
        $this->assertSame(['user', 'notice'], array_column($this->json()['messages'], 'role'));
        $this->assertStringContainsString('Start a new conversation', $this->json()['messages'][1]['text']);
        $this->assertCount(1, FixtureProvider::$chats);
    }

    public function testAFailureIsSaid(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        FixtureProvider::queue('assistant', new RuntimeException('Down'));
        $this->post('/assistant/ask', ['message' => 'Hi']);
        $this->assertResponseOk();
        $this->assertSame(['user', 'notice'], array_column($this->json()['messages'], 'role'));
        $this->assertSame(1, $this->fetchTable('AiRuns')->find()->where(['task' => 'assistant', 'outcome' => 'error'])->count());
    }

    public function testConversationsAreTheirPersonsOwn(): void
    {
        $reader = $this->signIn('reader');
        $this->enableAi();
        $this->turn('Hello.');
        $this->post('/assistant/ask', ['message' => 'Hi']);
        $id = $this->json()['conversation']['id'];
        $this->get('/assistant');
        $this->assertSame('Hi', $this->json()['conversations'][0]['title']);

        $this->signIn('instructor');
        $this->get('/assistant/view/' . $id);
        $this->assertResponseCode(404);
        $this->post('/assistant/ask', ['message' => 'Hi', 'conversation_id' => $id]);
        $this->assertResponseCode(404);
        $this->post('/assistant/delete/' . $id);
        $this->assertResponseCode(404);
        $this->get('/assistant');
        $this->assertSame([], $this->json()['conversations']);

        $this->session(['Auth' => $this->fetchTable('Users')->get($reader->id)]);
        $this->post('/assistant/delete/' . $id);
        $this->assertResponseOk();
        $this->assertSame(0, $this->fetchTable('AiMessages')->find()->count());
    }

    public function testAnEmptyMessageIsRefused(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        $this->post('/assistant/ask', ['message' => '  ']);
        $this->assertResponseCode(422);
        $this->assertCount(0, FixtureProvider::$chats);
    }
}
