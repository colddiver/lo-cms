<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * One request to a model: a task in a category, with the record it concerns.
 */
final class AiRequest
{
    /**
     * @param string $task Feature name, e.g. translate_record
     * @param string $category translation, drafting, analysis or assistant
     * @param string $prompt The user message
     * @param string|null $system System instructions
     * @param string|null $recordSource Table alias of the record concerned (checked against what may be sent)
     * @param string|int|null $recordId Record id
     * @param bool $confidential Content marked confidential: never sent
     */
    public function __construct(
        public readonly string $task,
        public readonly string $category,
        public readonly string $prompt,
        public readonly ?string $system = null,
        public readonly ?string $recordSource = null,
        public readonly string|int|null $recordId = null,
        public readonly bool $confidential = false,
    ) {
    }
}
