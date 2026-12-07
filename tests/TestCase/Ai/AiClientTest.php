<?php
declare(strict_types=1);

namespace App\Test\TestCase\Ai;

use App\Ai\AiClient;
use App\Ai\AiRefusedException;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Ai\AiUnavailableException;
use App\Ai\Guards;
use App\Ai\Provider\FixtureProvider;
use App\Service\CurrentUser;
use App\Test\TestCase\SeededTestCase;
use RuntimeException;

class AiClientTest extends SeededTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
    }

    /**
     * @param array<string, mixed> $stored Stored settings
     * @param array<string, string> $env Environment
     * @return \App\Ai\AiClient
     */
    private function client(array $stored = [], array $env = []): AiClient
    {
        return new AiClient(new AiSettings($stored, $env));
    }

    private function fixtureEnv(): array
    {
        return ['AI_CONNECTION_1_TYPE' => 'fixture', 'AI_CONNECTION_1_MODEL' => 'recorded', 'AI_CATEGORY_TRANSLATION' => '1'];
    }

    public function testOffByDefaultAndRecorded(): void
    {
        $client = $this->client();
        $this->assertFalse($client->isEnabled('translation'));
        try {
            $client->run(new AiRequest('translate', 'translation', 'Hello'));
            $this->fail('Expected AI to be off');
        } catch (AiUnavailableException $e) {
            $this->assertNotSame('', $e->userMessage());
        }
        $run = $this->fetchTable('AiRuns')->find()->firstOrFail();
        $this->assertSame('off', $run->get('outcome'));
    }

    public function testSuccessfulRunIsRecordedWithTokensAndUser(): void
    {
        CurrentUser::set('00000000-0000-4000-8000-000000000001');
        FixtureProvider::queue('translate', 'Bonjour');
        $response = $this->client([], $this->fixtureEnv())->run(new AiRequest('translate', 'translation', 'Hello', recordSource: 'LearningObjects', recordId: 4));

        $this->assertSame('Bonjour', $response->text);
        $run = $this->fetchTable('AiRuns')->get($response->runId);
        $this->assertSame('ok', $run->get('outcome'));
        $this->assertSame('recorded', $run->get('model'));
        $this->assertSame('fixture', $run->get('provider'));
        $this->assertSame('LearningObjects', $run->get('record_source'));
        $this->assertSame('4', $run->get('record_id'));
        $this->assertSame('00000000-0000-4000-8000-000000000001', $run->get('user_id'));
        $this->assertNotNull($run->get('output_tokens'));
    }

    public function testRecordedAnswerFromFile(): void
    {
        $response = $this->client([], $this->fixtureEnv())->run(new AiRequest('greeting', 'translation', 'Hello {0}'));
        $this->assertSame('Bonjour {0}', $response->text);
    }

    public function testFailuresBecomeOneCalmError(): void
    {
        FixtureProvider::queue('translate', new RuntimeException('HTTP 529 overloaded sk-abcdefghijklmnop'));
        try {
            $this->client([], $this->fixtureEnv())->run(new AiRequest('translate', 'translation', 'Hello'));
            $this->fail('Expected failure');
        } catch (AiUnavailableException $e) {
            $this->assertNotInstanceOf(AiRefusedException::class, $e);
        }
        $run = $this->fetchTable('AiRuns')->find()->firstOrFail();
        $this->assertSame('error', $run->get('outcome'));
        $this->assertStringContainsString('overloaded', $run->get('error'));
        $this->assertStringNotContainsString('ghijklmnop', $run->get('error'), 'keys are redacted');
    }

    public function testWhatMayBeSent(): void
    {
        $env = $this->fixtureEnv();
        // Default: exams stay in-house.
        $this->expectException(AiRefusedException::class);
        try {
            $this->client([], $env)->run(new AiRequest('translate', 'translation', 'Q1', recordSource: 'Exams', recordId: 1));
        } finally {
            $this->assertSame([], FixtureProvider::$received, 'nothing was sent');
        }
    }

    public function testConfidentialAndAdministratorChoices(): void
    {
        $stored = ['ai.sendable' => ['translation' => ['Exams']]];
        FixtureProvider::queue('translate', 'ok');
        $this->client($stored, $this->fixtureEnv())->run(new AiRequest('translate', 'translation', 'Q1', recordSource: 'Exams'));
        $this->assertCount(1, FixtureProvider::$received);

        $this->expectException(AiRefusedException::class);
        $this->client($stored, $this->fixtureEnv())->run(new AiRequest('translate', 'translation', 'LO', recordSource: 'LearningObjects'));
    }

    public function testConfidentialIsNeverSent(): void
    {
        $this->expectException(AiRefusedException::class);
        $this->client([], $this->fixtureEnv())->run(new AiRequest('translate', 'translation', 'secret', recordSource: 'LearningObjects', confidential: true));
    }

    public function testInputCapAndAnswerChecks(): void
    {
        $stored = ['ai.categories' => ['translation' => ['max_input_chars' => 10]]];
        try {
            $this->client($stored, $this->fixtureEnv())->run(new AiRequest('translate', 'translation', str_repeat('x', 11)));
            $this->fail('Expected input cap');
        } catch (AiRefusedException) {
        }
        $this->assertSame([], FixtureProvider::$received);

        FixtureProvider::queue('translate', 'Bonjour');
        $source = 'Hello {0}';
        try {
            $this->client([], $this->fixtureEnv())->run(new AiRequest('translate', 'translation', $source), fn($answer) => Guards::translation($source, $answer));
            $this->fail('Expected the placeholder check to refuse the answer');
        } catch (AiRefusedException) {
        }
        $this->assertSame('refused', $this->fetchTable('AiRuns')->find()->orderByDesc('id')->firstOrFail()->get('outcome'));
    }

    public function testSettingsPageWinsOverEnvironmentFieldByField(): void
    {
        $stored = [
            'ai.connections' => [1 => ['name' => 'Local', 'type' => '', 'endpoint' => 'http://ollama:11434/v1', 'model' => '', 'key_enc' => AiSettings::encrypt('k-123')]],
            'ai.categories' => ['drafting' => ['connection' => 'off']],
        ];
        $env = ['AI_CONNECTION_1_TYPE' => 'openai', 'AI_CONNECTION_1_MODEL' => 'llama', 'AI_CONNECTION_1_ENDPOINT' => 'http://ignored', 'AI_CATEGORY_DRAFTING' => '1', 'AI_CATEGORY_ANALYSIS' => '1'];
        $settings = new AiSettings($stored, $env);
        $connection = $settings->connection(1);
        $this->assertNotNull($connection);
        $this->assertSame('Local', $connection->name);
        $this->assertSame('openai', $connection->type);
        $this->assertSame('http://ollama:11434/v1', $connection->endpoint);
        $this->assertSame('llama', $connection->model);
        $this->assertSame('k-123', $connection->key);
        $this->assertNull($settings->category('drafting')['connection'], 'explicitly off on the settings page');
        $this->assertSame(1, $settings->category('analysis')['connection'], 'from the environment');
        $this->assertSame(8000, $settings->category('translation')['max_tokens']);
    }

    public function testGuards(): void
    {
        $this->assertNull(Guards::translation("# Title\n\n- See [the guide](/references/3) for {0}", "# Titre\n\n- Voir [le guide](/references/3) pour {0}"));
        $this->assertNotNull(Guards::links('[a](/references/3)', '[a](/references/4)'));
        $this->assertNotNull(Guards::markdownStructure("# A\n- b", 'A b'));
        $this->assertNotNull(Guards::placeholders('{0} and {1}', '{0}'));
    }
}
