<?php
declare(strict_types=1);

namespace App\Ai;

use SensitiveParameter;

/**
 * A named connection: provider type, endpoint, key, default model.
 */
final class Connection
{
    public const ANTHROPIC = 'anthropic';
    public const OPENAI = 'openai';
    public const FIXTURE = 'fixture';

    /**
     * @param string $name Name shown to administrators
     * @param string $type anthropic, openai (OpenAI-compatible) or fixture
     * @param string|null $endpoint Base URL
     * @param string|null $key API key
     * @param string|null $model Default model
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly ?string $endpoint,
        #[SensitiveParameter]
        public readonly ?string $key,
        public readonly ?string $model,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['name' => $this->name, 'type' => $this->type, 'endpoint' => $this->endpoint, 'key' => $this->key ? '***' : null, 'model' => $this->model];
    }
}
