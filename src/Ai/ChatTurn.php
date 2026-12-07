<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * One model call in a conversation with tools: the text it wrote, the tools it asks to call, and
 * the provider's own form of the turn (`raw`), replayed as it is within the same turn so nothing
 * the model returned (thinking blocks, for instance) is lost or altered.
 */
final class ChatTurn
{
    public const END = 'end';
    public const TOOL_USE = 'tool_use';

    /**
     * @param string $text Text written
     * @param list<array{id: string, name: string, input: array<string, mixed>}> $calls Tool calls
     * @param string $stop end or tool_use
     * @param mixed $raw The provider's form of the turn, for the next call of the same turn
     * @param string $model Model that answered
     * @param int|null $inputTokens Input tokens
     * @param int|null $outputTokens Output tokens
     * @param int|null $runId ai_runs id (set by AiClient)
     */
    public function __construct(
        public readonly string $text,
        public readonly array $calls,
        public readonly string $stop,
        public readonly mixed $raw,
        public readonly string $model,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public ?int $runId = null,
    ) {
    }
}
