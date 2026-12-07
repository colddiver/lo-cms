<?php
declare(strict_types=1);

namespace App\Ai;

use App\Ai\Provider\AnthropicProvider;
use App\Ai\Provider\ChatProviderInterface;
use App\Ai\Provider\FixtureProvider;
use App\Ai\Provider\OpenAiCompatibleProvider;
use App\Model\Table\AiRunsTable;
use App\Service\CurrentUser;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * The one gateway every AI feature goes through. It picks the connection
 * for the task's category, checks what may be sent, caps the input, calls
 * the provider, checks the answer, records the run in ai_runs, and turns
 * any failure into AiUnavailableException.
 *
 * Nothing it returns is saved: the caller shows it for a person to review.
 */
class AiClient
{
    /**
     * @var array<string, \App\Ai\Provider\ProviderInterface>
     */
    private array $providers;

    /**
     * @param \App\Ai\AiSettings $settings Settings
     * @param array<string, \App\Ai\Provider\ProviderInterface> $providers Providers by connection type (tests)
     */
    public function __construct(private AiSettings $settings, array $providers = [])
    {
        $this->providers = $providers + [
            Connection::ANTHROPIC => new AnthropicProvider(),
            Connection::OPENAI => new OpenAiCompatibleProvider(),
            Connection::FIXTURE => new FixtureProvider(),
        ];
    }

    /**
     * @return self
     */
    public static function fromSettings(): self
    {
        return new self(AiSettings::load());
    }

    /**
     * Whether a category has a model connected.
     *
     * @param string $category Category
     * @return bool
     */
    public function isEnabled(string $category): bool
    {
        $n = $this->settings->category($category)['connection'];

        return $n !== null && $this->settings->connection($n) !== null;
    }

    /**
     * Whether a category has a model connected and may receive content of this record type.
     *
     * @param string $category Category
     * @param string|null $source Table alias
     * @return bool
     */
    public function isOffered(string $category, ?string $source): bool
    {
        return $this->isEnabled($category) && $this->settings->maySend($category, $source);
    }

    /**
     * Whether content of this record type may be sent for this category (connected or not): a
     * feature includes optional content, such as exam text, only when it may.
     *
     * @param string $category Category
     * @param string $source Table alias
     * @return bool
     */
    public function maySend(string $category, string $source): bool
    {
        return $this->settings->maySend($category, $source);
    }

    /**
     * @param \App\Ai\AiRequest $request Request
     * @param callable(string): (string|null)|null $check Code check on the answer: an error message refuses it
     * @return \App\Ai\AiResponse
     * @throws \App\Ai\AiUnavailableException
     */
    public function run(AiRequest $request, ?callable $check = null): AiResponse
    {
        $category = $this->settings->category($request->category);
        $connection = $category['connection'] !== null ? $this->settings->connection($category['connection']) : null;
        $model = null;
        if ($connection !== null) {
            $model = $category['model'] ?? $connection->model ?? ($connection->type === Connection::ANTHROPIC ? AnthropicProvider::DEFAULT_MODEL : null);
        }
        $run = [
            'task' => $request->task,
            'category' => $request->category,
            'connection' => $connection?->name,
            'provider' => $connection?->type,
            'model' => $model,
            'record_source' => $request->recordSource,
            'record_id' => $request->recordId !== null ? (string)$request->recordId : null,
        ];

        if ($connection === null || $model === null) {
            $this->record($run + ['outcome' => AiRunsTable::OUTCOME_OFF]);
            throw new AiUnavailableException("AI is off for category {$request->category}.");
        }
        if ($request->confidential || !$this->settings->maySend($request->category, $request->recordSource)) {
            $this->record($run + ['outcome' => AiRunsTable::OUTCOME_REFUSED, 'error' => 'Content may not be sent for this category.']);
            throw new AiRefusedException('Content may not leave the server for this category.');
        }
        $size = mb_strlen($request->prompt) + mb_strlen((string)$request->system);
        if ($size > $category['max_input_chars']) {
            $this->record($run + [
                'outcome' => AiRunsTable::OUTCOME_REFUSED,
                'error' => "Input of {$size} characters exceeds the limit of {$category['max_input_chars']}.",
            ]);
            throw new AiRefusedException('Input too large for this category.');
        }

        $provider = $this->providers[$connection->type] ?? null;
        $started = hrtime(true);
        try {
            if ($provider === null) {
                throw new AiUnavailableException("No provider for type {$connection->type}.");
            }
            $response = $provider->complete($request, $connection, $model, [
                'timeout' => $category['timeout'],
                'max_tokens' => $category['max_tokens'],
            ]);
        } catch (Throwable $e) {
            $outcome = $e instanceof AiRefusedException ? AiRunsTable::OUTCOME_REFUSED : AiRunsTable::OUTCOME_ERROR;
            $this->record($run + ['outcome' => $outcome, 'error' => $this->describe($e), 'latency_ms' => $this->elapsed($started)]);
            Log::warning(sprintf('AI %s/%s failed: %s', $request->category, $request->task, $this->describe($e)));
            throw $e instanceof AiUnavailableException ? $e : new AiUnavailableException('AI call failed.', 0, $e);
        }

        $tokens = [
            'model' => $response->model ?: $model,
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
            'latency_ms' => $this->elapsed($started),
        ];
        $problem = $check !== null ? $check($response->text) : null;
        if ($problem !== null) {
            $this->record($run + $tokens + ['outcome' => AiRunsTable::OUTCOME_REFUSED, 'error' => 'Check failed: ' . $problem]);
            throw new AiRefusedException('Answer failed a check: ' . $problem);
        }
        $response->runId = $this->record($run + $tokens + ['outcome' => AiRunsTable::OUTCOME_OK]);

        return $response;
    }

    /**
     * One model call of a conversation with tools, with the same checks and run log as run().
     * Each call is a run of its own, so a turn that calls tools records several.
     *
     * @param string $task Feature name
     * @param string $category Category
     * @param string $system System instructions
     * @param list<array<string, mixed>> $transcript Transcript (App\Ai\Provider\ChatProviderInterface)
     * @param list<array{name: string, description: string, schema: array<string, mixed>}> $tools Tools
     * @param string|null $recordSource Table alias of the record concerned
     * @param string|int|null $recordId Record id
     * @return \App\Ai\ChatTurn
     * @throws \App\Ai\AiUnavailableException
     */
    public function chat(
        string $task,
        string $category,
        string $system,
        array $transcript,
        array $tools,
        ?string $recordSource = null,
        string|int|null $recordId = null,
    ): ChatTurn {
        $settings = $this->settings->category($category);
        $connection = $settings['connection'] !== null ? $this->settings->connection($settings['connection']) : null;
        $model = null;
        if ($connection !== null) {
            $model = $settings['model'] ?? $connection->model ?? ($connection->type === Connection::ANTHROPIC ? AnthropicProvider::DEFAULT_MODEL : null);
        }
        $run = [
            'task' => $task,
            'category' => $category,
            'connection' => $connection?->name,
            'provider' => $connection?->type,
            'model' => $model,
            'record_source' => $recordSource,
            'record_id' => $recordId !== null ? (string)$recordId : null,
        ];
        if ($connection === null || $model === null) {
            $this->record($run + ['outcome' => AiRunsTable::OUTCOME_OFF]);
            throw new AiUnavailableException("AI is off for category {$category}.");
        }
        $size = mb_strlen($system) + mb_strlen((string)json_encode($transcript, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR))
            + mb_strlen((string)json_encode($tools, JSON_UNESCAPED_UNICODE));
        if ($size > $settings['max_input_chars']) {
            $this->record($run + [
                'outcome' => AiRunsTable::OUTCOME_REFUSED,
                'error' => "Input of {$size} characters exceeds the limit of {$settings['max_input_chars']}.",
            ]);
            throw new AiRefusedException('Input too large for this category.');
        }
        $provider = $this->providers[$connection->type] ?? null;
        $started = hrtime(true);
        try {
            if (!$provider instanceof ChatProviderInterface) {
                throw new AiUnavailableException("The provider for type {$connection->type} does not hold conversations with tools.");
            }
            $turn = $provider->chat($system, $transcript, $tools, $connection, $model, [
                'timeout' => $settings['timeout'],
                'max_tokens' => $settings['max_tokens'],
            ]);
        } catch (Throwable $e) {
            $outcome = $e instanceof AiRefusedException ? AiRunsTable::OUTCOME_REFUSED : AiRunsTable::OUTCOME_ERROR;
            $this->record($run + ['outcome' => $outcome, 'error' => $this->describe($e), 'latency_ms' => $this->elapsed($started)]);
            Log::warning(sprintf('AI %s/%s failed: %s', $category, $task, $this->describe($e)));
            throw $e instanceof AiUnavailableException ? $e : new AiUnavailableException('AI call failed.', 0, $e);
        }
        $turn->runId = $this->record($run + [
            'model' => $turn->model ?: $model,
            'input_tokens' => $turn->inputTokens,
            'output_tokens' => $turn->outputTokens,
            'latency_ms' => $this->elapsed($started),
            'outcome' => AiRunsTable::OUTCOME_OK,
        ]);

        return $turn;
    }

    /**
     * @param array<string, mixed> $data Run fields
     * @return int|null ai_runs id
     */
    private function record(array $data): ?int
    {
        try {
            $runs = TableRegistry::getTableLocator()->get('AiRuns');
            $row = $runs->newEntity($data + ['user_id' => CurrentUser::id()], ['accessibleFields' => ['*' => true]]);
            $runs->saveOrFail($row);

            return (int)$row->get('id');
        } catch (Throwable $e) {
            Log::error('Could not record AI run: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Error text without secrets.
     *
     * @param \Throwable $e Error
     * @return string
     */
    private function describe(Throwable $e): string
    {
        $message = $e::class . ': ' . $e->getMessage();
        if ($e->getPrevious() !== null) {
            $message .= ' / ' . $e->getPrevious()->getMessage();
        }

        return mb_substr((string)preg_replace('/(sk-[A-Za-z0-9_-]{6})[A-Za-z0-9_-]+/', '$1…', $message), 0, 2000);
    }

    /**
     * @param float|int $started hrtime(true) at start
     * @return int Milliseconds
     */
    private function elapsed(int|float $started): int
    {
        return (int)round((hrtime(true) - $started) / 1e6);
    }
}
