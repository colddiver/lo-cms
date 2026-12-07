<?php
declare(strict_types=1);

namespace App\Test\TestCase\Ai;

use App\Ai\AiRequest;
use App\Ai\Connection;
use App\Ai\Provider\OpenAiCompatibleProvider;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\TestSuite\TestCase;

class OpenAiCompatibleProviderTest extends TestCase
{
    public function testChatCompletionsRequestAndResponse(): void
    {
        $body = json_encode(['model' => 'llama-3', 'choices' => [['message' => ['content' => 'Salut'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 3]]);
        Client::addMockResponse('POST', 'http://local:8000/v1/chat/completions', new Response(['HTTP/1.1 200 OK', 'Content-Type: application/json'], (string)$body), [
            'match' => function ($request) {
                $sent = json_decode((string)$request->getBody(), true);

                return $request->getHeaderLine('Authorization') === 'Bearer k'
                    && $sent['messages'][0] === ['role' => 'system', 'content' => 'Translate.']
                    && $sent['max_tokens'] === 100;
            },
        ]);
        $response = (new OpenAiCompatibleProvider())->complete(
            new AiRequest('translate', 'translation', 'Hi', 'Translate.'),
            new Connection('local', Connection::OPENAI, 'http://local:8000/v1/', 'k', 'llama-3'),
            'llama-3',
            ['timeout' => 5, 'max_tokens' => 100],
        );
        $this->assertSame('Salut', $response->text);
        $this->assertSame(12, $response->inputTokens);
        $this->assertSame(3, $response->outputTokens);
    }

    public function testToolCallsAndResultsAreMappedBothWays(): void
    {
        $body = json_encode(['model' => 'llama-3', 'choices' => [['message' => ['content' => null, 'tool_calls' => [
            ['id' => 'c2', 'type' => 'function', 'function' => ['name' => 'read_help', 'arguments' => '{"words":"coverage"}']],
        ]], 'finish_reason' => 'tool_calls']]]);
        $sent = null;
        Client::addMockResponse('POST', 'http://local:8000/v1/chat/completions', new Response(['HTTP/1.1 200 OK', 'Content-Type: application/json'], (string)$body), [
            'match' => function ($request) use (&$sent) {
                $sent = json_decode((string)$request->getBody(), true);

                return true;
            },
        ]);
        $turn = (new OpenAiCompatibleProvider())->chat(
            'Help.',
            [
                ['type' => 'user', 'text' => 'Hi'],
                ['type' => 'assistant', 'text' => '', 'calls' => [['id' => 'c1', 'name' => 'search_courseware', 'input' => ['words' => 'fire']]], 'raw' => null],
                ['type' => 'tool_results', 'results' => [['id' => 'c1', 'content' => '{"count":0}', 'error' => false]]],
            ],
            [['name' => 'read_help', 'description' => 'The manual.', 'schema' => ['type' => 'object', 'properties' => []]]],
            new Connection('local', Connection::OPENAI, 'http://local:8000/v1/', null, 'llama-3'),
            'llama-3',
            ['timeout' => 5, 'max_tokens' => 100],
        );
        $this->assertSame('tool_use', $turn->stop);
        $this->assertSame([['id' => 'c2', 'name' => 'read_help', 'input' => ['words' => 'coverage']]], $turn->calls);
        $this->assertSame('function', $sent['tools'][0]['type']);
        $this->assertSame('read_help', $sent['tools'][0]['function']['name']);
        $this->assertSame(['system', 'user', 'assistant', 'tool'], array_column($sent['messages'], 'role'));
        $this->assertSame('{"words":"fire"}', $sent['messages'][2]['tool_calls'][0]['function']['arguments']);
        $this->assertSame(['role' => 'tool', 'tool_call_id' => 'c1', 'content' => '{"count":0}'], $sent['messages'][3]);
    }
}
