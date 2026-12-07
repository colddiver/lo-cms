<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * A model's answer, with what it cost. `runId` is the ai_runs row, to record
 * on revisions as "AI-assisted" when a person accepts the suggestion.
 */
final class AiResponse
{
    /**
     * @param string $text Answer text
     * @param string $model Model that answered
     * @param int|null $inputTokens Input tokens
     * @param int|null $outputTokens Output tokens
     * @param int|null $runId ai_runs id (set by AiClient)
     */
    public function __construct(
        public readonly string $text,
        public readonly string $model,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public ?int $runId = null,
    ) {
    }
}
