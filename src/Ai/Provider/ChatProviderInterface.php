<?php
declare(strict_types=1);

namespace App\Ai\Provider;

use App\Ai\ChatTurn;
use App\Ai\Connection;

/**
 * A provider that holds a conversation with tools.
 *
 * The transcript is provider-neutral, in order:
 * - `['type' => 'user', 'text' => '…']`
 * - `['type' => 'assistant', 'text' => '…', 'calls' => [...], 'raw' => mixed|null]`: `raw` is the
 *   provider's own form of a turn from the same request (null for earlier turns, replayed as text)
 * - `['type' => 'tool_results', 'results' => [['id' => '…', 'content' => '…', 'error' => bool]]]`
 *
 * Tools: `['name' => '…', 'description' => '…', 'schema' => JSON Schema of the input]`.
 */
interface ChatProviderInterface
{
    /**
     * @param string $system System instructions
     * @param list<array<string, mixed>> $transcript Transcript
     * @param list<array{name: string, description: string, schema: array<string, mixed>}> $tools Tools
     * @param \App\Ai\Connection $connection Connection
     * @param string $model Model id
     * @param array{timeout: int, max_tokens: int} $limits Limits for the category
     * @return \App\Ai\ChatTurn
     */
    public function chat(string $system, array $transcript, array $tools, Connection $connection, string $model, array $limits): ChatTurn;
}
