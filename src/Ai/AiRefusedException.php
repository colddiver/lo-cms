<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * The model answered, but the answer was refused: by the model itself
 * (refusal) or by a code check (a placeholder, link or structure broken).
 */
class AiRefusedException extends AiUnavailableException
{
    /**
     * @return string
     */
    public function userMessage(): string
    {
        return __('The AI suggestion was set aside because it did not pass the checks. You can try again or continue without it.');
    }
}
