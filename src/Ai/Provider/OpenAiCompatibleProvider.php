<?php
declare(strict_types=1);

namespace App\Ai\Provider;

use App\Ai\AiRequest;
use App\Ai\AiResponse;
use App\Ai\ChatTurn;
use App\Ai\Connection;
use Cake\Http\Client;
use RuntimeException;

/**
 * Any service speaking the chat completions API: OpenRouter, local and
 * self-hosted models (Ollama, vLLM, llama.cpp), and most others.
 */
class OpenAiCompatibleProvider implements ProviderInterface, ChatProviderInterface
{
    /**
     * @param \Cake\Http\Client|null $http HTTP client (tests)
     */
    public function __construct(private ?Client $http = null)
    {
    }

    /**
     * @inheritDoc
     */
    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        if (!$connection->endpoint) {
            throw new RuntimeException('No endpoint for this connection.');
        }
        $messages = [];
        if ($request->system !== null) {
            $messages[] = ['role' => 'system', 'content' => $request->system];
        }
        $messages[] = ['role' => 'user', 'content' => $request->prompt];
        $headers = ['Content-Type' => 'application/json'];
        if ($connection->key) {
            $headers['Authorization'] = 'Bearer ' . $connection->key;
        }
        $http = $this->http ?? new Client(['timeout' => $limits['timeout']]);
        $response = $http->post(
            rtrim($connection->endpoint, '/') . '/chat/completions',
            (string)json_encode(['model' => $model, 'messages' => $messages, 'max_tokens' => $limits['max_tokens']]),
            ['headers' => $headers, 'timeout' => $limits['timeout']],
        );
        if (!$response->isOk()) {
            throw new RuntimeException(sprintf('HTTP %d: %s', $response->getStatusCode(), mb_substr($response->getStringBody(), 0, 500)));
        }
        $data = $response->getJson();
        $choice = $data['choices'][0] ?? null;
        if (!is_array($choice) || !isset($choice['message']['content'])) {
            throw new RuntimeException('Unexpected response shape.');
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new RuntimeException('The answer was cut off at the output limit.');
        }

        return new AiResponse(
            (string)$choice['message']['content'],
            (string)($data['model'] ?? $model),
            isset($data['usage']['prompt_tokens']) ? (int)$data['usage']['prompt_tokens'] : null,
            isset($data['usage']['completion_tokens']) ? (int)$data['usage']['completion_tokens'] : null,
        );
    }

    /**
     * Chat completions with function tools (`tools`, `tool_calls`, `role: tool`). A server whose
     * model does not support tools answers without calling any.
     *
     * @inheritDoc
     */
    public function chat(string $system, array $transcript, array $tools, Connection $connection, string $model, array $limits): ChatTurn
    {
        if (!$connection->endpoint) {
            throw new RuntimeException('No endpoint for this connection.');
        }
        $messages = [['role' => 'system', 'content' => $system]];
        foreach ($transcript as $item) {
            if ($item['type'] === 'user') {
                $messages[] = ['role' => 'user', 'content' => (string)$item['text']];
            } elseif ($item['type'] === 'assistant') {
                $message = ['role' => 'assistant', 'content' => (string)$item['text'] !== '' ? (string)$item['text'] : null];
                if (!empty($item['calls'])) {
                    $message['tool_calls'] = array_map(fn(array $call) => [
                        'id' => $call['id'],
                        'type' => 'function',
                        'function' => ['name' => $call['name'], 'arguments' => (string)json_encode((object)$call['input'])],
                    ], $item['calls']);
                }
                $messages[] = $message;
            } elseif ($item['type'] === 'tool_results') {
                foreach ($item['results'] as $result) {
                    $messages[] = ['role' => 'tool', 'tool_call_id' => $result['id'], 'content' => (string)$result['content']];
                }
            }
        }
        $headers = ['Content-Type' => 'application/json'];
        if ($connection->key) {
            $headers['Authorization'] = 'Bearer ' . $connection->key;
        }
        $body = [
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => $limits['max_tokens'],
            'tools' => array_map(fn(array $tool) => ['type' => 'function', 'function' => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'parameters' => $tool['schema'],
            ]], $tools),
        ];
        $http = $this->http ?? new Client(['timeout' => $limits['timeout']]);
        $response = $http->post(
            rtrim($connection->endpoint, '/') . '/chat/completions',
            (string)json_encode($body),
            ['headers' => $headers, 'timeout' => $limits['timeout']],
        );
        if (!$response->isOk()) {
            throw new RuntimeException(sprintf('HTTP %d: %s', $response->getStatusCode(), mb_substr($response->getStringBody(), 0, 500)));
        }
        $data = $response->getJson();
        $choice = $data['choices'][0] ?? null;
        if (!is_array($choice) || !is_array($choice['message'] ?? null)) {
            throw new RuntimeException('Unexpected response shape.');
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new RuntimeException('The answer was cut off at the output limit.');
        }
        $calls = [];
        foreach ((array)($choice['message']['tool_calls'] ?? []) as $call) {
            $input = json_decode((string)($call['function']['arguments'] ?? '{}'), true);
            $calls[] = ['id' => (string)($call['id'] ?? ''), 'name' => (string)($call['function']['name'] ?? ''), 'input' => is_array($input) ? $input : []];
        }

        return new ChatTurn(
            (string)($choice['message']['content'] ?? ''),
            $calls,
            $calls ? ChatTurn::TOOL_USE : ChatTurn::END,
            null,
            (string)($data['model'] ?? $model),
            isset($data['usage']['prompt_tokens']) ? (int)$data['usage']['prompt_tokens'] : null,
            isset($data['usage']['completion_tokens']) ? (int)$data['usage']['completion_tokens'] : null,
        );
    }
}
