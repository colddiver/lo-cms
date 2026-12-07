<?php
declare(strict_types=1);

namespace App\Command;

use App\Ai\AiClient;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Ai\AiUnavailableException;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;

/**
 * Send a tiny request to each configured category and report what answered.
 *
 *     bin/cake ai check
 */
class AiCheckCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'ai check';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Send a tiny request to each AI category and report what answered.';
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io IO
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $settings = AiSettings::load();
        $client = new AiClient($settings);
        $failed = false;
        foreach (AiSettings::CATEGORIES as $category) {
            $conf = $settings->category($category);
            if (!$client->isEnabled($category)) {
                $io->out(sprintf('%-12s off', $category));
                continue;
            }
            $connection = $settings->connection((int)$conf['connection']);
            try {
                $response = $client->run(new AiRequest('ai_check', $category, 'Reply with the single word: ready'));
                $answer = trim(mb_substr($response->text, 0, 40));
                $io->success(sprintf('%-12s %s via %s (%s): %s', $category, $response->model, $connection?->name, $connection?->type, $answer));
            } catch (AiUnavailableException $e) {
                $failed = true;
                $reason = $e->getPrevious()?->getMessage() ?? $e->getMessage();
                $io->error(sprintf('%-12s %s (%s): %s', $category, $connection?->name, $connection?->type, $reason));
            }
        }

        return $failed ? static::CODE_ERROR : static::CODE_SUCCESS;
    }
}
