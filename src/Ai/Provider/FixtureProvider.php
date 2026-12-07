<?php
declare(strict_types=1);

namespace App\Ai\Provider;

use App\Ai\AiRequest;
use App\Ai\AiResponse;
use App\Ai\ChatTurn;
use App\Ai\Connection;
use RuntimeException;
use Throwable;

/**
 * Recorded answers, so every AI feature is tested without a network or a key.
 *
 * Answers are looked up by task: queued in code (`FixtureProvider::queue()`)
 * or read from tests/Fixture/ai/<task>.json ({"text": "..."}).
 *
 * Conversations with tools (`chat()`, task `assistant`): a queued answer is one turn as JSON,
 * `{"text": "…", "calls": [{"name": "…", "input": {…}}]}`; the recorded file `assistant.json` holds
 * `{"turns": [turn, …]}` and the turn used is the number of tool results since the last user
 * message, so a recorded script reads, calls tools, then answers. `{"scripts": [{"match": "…",
 * "turns": […]}]}` gives other turns when the person's last message contains `match`.
 */
class FixtureProvider implements ProviderInterface, ChatProviderInterface
{
    /**
     * @var array<string, list<string|\Throwable>>
     */
    private static array $queue = [];

    /**
     * @var list<\App\Ai\AiRequest>
     */
    public static array $received = [];

    /**
     * @param string $task Task
     * @param \Throwable|string $answer Answer text, or an exception to throw
     * @return void
     */
    public static function queue(string $task, string|Throwable $answer): void
    {
        self::$queue[$task][] = $answer;
    }

    /**
     * @return void
     */
    public static function reset(): void
    {
        self::$queue = [];
        self::$received = [];
        self::$chats = [];
    }

    /**
     * @inheritDoc
     */
    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        self::$received[] = $request;
        if (!empty(self::$queue[$request->task])) {
            $answer = array_shift(self::$queue[$request->task]);
        } else {
            $file = ($connection->endpoint ?: ROOT . DS . 'tests' . DS . 'Fixture' . DS . 'ai') . DS . $request->task . '.json';
            if (!is_file($file)) {
                throw new RuntimeException("No recorded answer for task {$request->task}.");
            }
            $answer = (string)(json_decode((string)file_get_contents($file), true)['text'] ?? '');
        }
        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return new AiResponse($answer, $model, (int)ceil(mb_strlen($request->prompt) / 4), (int)ceil(mb_strlen($answer) / 4));
    }

    /**
     * @var list<array{system: string, transcript: list<array<string, mixed>>, tools: list<array<string, mixed>>}>
     */
    public static array $chats = [];

    /**
     * @inheritDoc
     */
    public function chat(string $system, array $transcript, array $tools, Connection $connection, string $model, array $limits): ChatTurn
    {
        self::$chats[] = ['system' => $system, 'transcript' => $transcript, 'tools' => $tools];
        if (!empty(self::$queue['assistant'])) {
            $answer = array_shift(self::$queue['assistant']);
            if ($answer instanceof Throwable) {
                throw $answer;
            }
            $turn = json_decode($answer, true);
        } else {
            $file = ($connection->endpoint ?: ROOT . DS . 'tests' . DS . 'Fixture' . DS . 'ai') . DS . 'assistant.json';
            if (!is_file($file)) {
                throw new RuntimeException('No recorded answer for task assistant.');
            }
            $step = 0;
            foreach (array_reverse($transcript) as $item) {
                if ($item['type'] === 'user') {
                    break;
                }
                $step += $item['type'] === 'tool_results' ? 1 : 0;
            }
            $recorded = (array)json_decode((string)file_get_contents($file), true);
            $turns = (array)($recorded['turns'] ?? []);
            // A script whose `match` is in the person's last message replaces the default turns.
            $asked = '';
            foreach ($transcript as $item) {
                $asked = $item['type'] === 'user' ? (string)$item['text'] : $asked;
            }
            foreach ((array)($recorded['scripts'] ?? []) as $script) {
                if (is_array($script) && str_contains($asked, (string)($script['match'] ?? "\0"))) {
                    $turns = (array)($script['turns'] ?? []);
                    break;
                }
            }
            $turn = $turns[min($step, count($turns) - 1)] ?? null;
        }
        if (!is_array($turn)) {
            throw new RuntimeException('A recorded turn is not JSON.');
        }
        $calls = [];
        foreach ((array)($turn['calls'] ?? []) as $i => $call) {
            $calls[] = ['id' => 'call_' . count(self::$chats) . '_' . $i, 'name' => (string)$call['name'], 'input' => (array)($call['input'] ?? [])];
        }
        $text = (string)($turn['text'] ?? '');
        $size = mb_strlen($system) + mb_strlen((string)json_encode($transcript));

        $stop = $calls ? ChatTurn::TOOL_USE : ChatTurn::END;

        return new ChatTurn($text, $calls, $stop, null, $model, (int)ceil($size / 4), (int)ceil(mb_strlen($text) / 4) + 10);
    }
}
