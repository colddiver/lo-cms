<?php
declare(strict_types=1);

namespace App\Ai\Provider;

use App\Ai\AiRequest;
use App\Ai\AiResponse;
use App\Ai\Connection;

/**
 * A model provider. Implementations throw on any failure; AiClient turns
 * every failure into AiUnavailableException and records it.
 */
interface ProviderInterface
{
    /**
     * @param \App\Ai\AiRequest $request Request
     * @param \App\Ai\Connection $connection Connection
     * @param string $model Model id
     * @param array{timeout: int, max_tokens: int} $limits Limits for the category
     * @return \App\Ai\AiResponse
     */
    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse;
}
