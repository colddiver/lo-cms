<?php
declare(strict_types=1);

namespace App\Ai;

use RuntimeException;

/**
 * The one error a page sees from any AI feature. The detail is in ai_runs
 * and the log; the page shows `userMessage()` calmly.
 */
class AiUnavailableException extends RuntimeException
{
    /**
     * @return string
     */
    public function userMessage(): string
    {
        return __('AI assistance is not available right now. You can continue without it.');
    }
}
