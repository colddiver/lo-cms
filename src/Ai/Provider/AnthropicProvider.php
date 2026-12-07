<?php
declare(strict_types=1);

namespace App\Ai\Provider;

use Anthropic\Client;
use App\Ai\AiRefusedException;
use App\Ai\AiRequest;
use App\Ai\AiResponse;
use App\Ai\ChatTurn;
use App\Ai\Connection;
use RuntimeException;

/**
 * Anthropic's Messages API, through the official PHP SDK.
 *
 * On models that support it, the server-side refusal fallback is on
 * (`fallbacks: "default"`), so a request a safety classifier declines is
 * retried on a suitable model instead of simply stopping.
 */
class AnthropicProvider implements ProviderInterface, ChatProviderInterface
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /**
     * Models that accept `fallbacks: "default"`.
     *
     * @var list<string>
     */
    public const FALLBACK_MODELS = ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];

    /**
     * Messages API with client tools. Within a turn, the assistant's content blocks are replayed as
     * they came back (thinking blocks included); earlier turns are replayed as their text.
     *
     * @inheritDoc
     */
    public function chat(string $system, array $transcript, array $tools, Connection $connection, string $model, array $limits): ChatTurn
    {
        $messages = [];
        foreach ($transcript as $item) {
            if ($item['type'] === 'user') {
                $messages[] = ['role' => 'user', 'content' => (string)$item['text']];
            } elseif ($item['type'] === 'assistant') {
                $messages[] = ['role' => 'assistant', 'content' => $item['raw'] ?? ((string)$item['text'] !== '' ? (string)$item['text'] : '…')];
            } elseif ($item['type'] === 'tool_results') {
                $messages[] = ['role' => 'user', 'content' => array_map(fn(array $result) => [
                    'type' => 'tool_result',
                    'toolUseID' => $result['id'],
                    'content' => (string)$result['content'],
                    'isError' => (bool)$result['error'],
                ], $item['results'])];
            }
        }
        $params = [
            'model' => $model,
            'maxTokens' => $limits['max_tokens'],
            'system' => $system,
            'messages' => $messages,
            'tools' => array_map(fn(array $tool) => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['schema'],
            ], $tools),
        ];
        $message = $this->client($connection, $limits)->beta->messages->create(...$this->withFallbacks($params, $model));
        if ($message->stopReason === 'refusal') {
            throw new AiRefusedException('Model refused: ' . ($message->stopDetails->category ?? 'unspecified'));
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('The answer was cut off at the output limit.');
        }
        $text = '';
        $calls = [];
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            } elseif ($block->type === 'tool_use') {
                $calls[] = ['id' => (string)$block->id, 'name' => (string)$block->name, 'input' => (array)$block->input];
            }
        }

        return new ChatTurn(
            $text,
            $calls,
            $calls ? ChatTurn::TOOL_USE : ChatTurn::END,
            $message->content,
            (string)$message->model,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
        );
    }

    /**
     * @param \App\Ai\Connection $connection Connection
     * @param array{timeout: int, max_tokens: int} $limits Limits
     * @return \Anthropic\Client
     */
    private function client(Connection $connection, array $limits): Client
    {
        if (!$connection->key) {
            // Never fall back to ambient credentials on the server.
            throw new RuntimeException('No API key for this connection.');
        }

        return new Client(
            apiKey: $connection->key,
            baseUrl: $connection->endpoint ?: null,
            requestOptions: ['timeout' => (float)$limits['timeout'], 'maxRetries' => 1],
            openTelemetry: false,
        );
    }

    /**
     * The server-side refusal fallback, on models that accept it.
     *
     * @param array<string, mixed> $params Parameters
     * @param string $model Model
     * @return array<string, mixed>
     */
    private function withFallbacks(array $params, string $model): array
    {
        if (in_array($model, self::FALLBACK_MODELS, true)) {
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }

        return $params;
    }

    /**
     * @inheritDoc
     */
    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        $params = [
            'model' => $model,
            'maxTokens' => $limits['max_tokens'],
            'messages' => [['role' => 'user', 'content' => $request->prompt]],
        ];
        if ($request->system !== null) {
            $params['system'] = $request->system;
        }
        $message = $this->client($connection, $limits)->beta->messages->create(...$this->withFallbacks($params, $model));

        if ($message->stopReason === 'refusal') {
            throw new AiRefusedException('Model refused: ' . ($message->stopDetails->category ?? 'unspecified'));
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('The answer was cut off at the output limit.');
        }

        return new AiResponse($text, (string)$message->model, $message->usage->inputTokens, $message->usage->outputTokens);
    }
}
