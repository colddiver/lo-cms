<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Model\Entity\AiConversation;
use App\Model\Entity\AiMessage;
use App\Service\Assistant\Assistant;
use App\Service\Assistant\AssistantTools;
use App\Service\Content\Markdown;
use App\Service\Help\HelpTopics;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\I18n;

/**
 * The assistant panel's endpoints (JSON): the person's conversations, one conversation, a new
 * message, deleting a conversation. Only when the `assistant` category is on, and only one's own
 * conversations.
 */
class AssistantController extends AppController
{
    /**
     * Conversations, most recent first.
     *
     * @param \App\Ai\AiClient $client Gateway
     * @return \Cake\Http\Response
     */
    public function index(AiClient $client): Response
    {
        $this->requireOn($client);
        $conversations = $this->fetchTable('AiConversations')->find()
            ->where(['user_id' => $this->userId()])
            ->orderByDesc('modified')->orderByDesc('id')
            ->limit(30)
            ->all();

        return $this->json(['conversations' => array_map(fn($c) => [
            'id' => (int)$c->get('id'),
            'title' => (string)$c->get('title'),
            'modified' => $c->get('modified')?->i18nFormat(),
        ], $conversations->toList())]);
    }

    /**
     * One conversation.
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string $id Conversation id
     * @return \Cake\Http\Response
     */
    public function view(AiClient $client, string $id): Response
    {
        $this->requireOn($client);
        $conversation = $this->own($id);
        $messages = $this->fetchTable('AiMessages')->find()->where(['ai_conversation_id' => $conversation->id])->orderByAsc('id')->all();

        return $this->json([
            'conversation' => ['id' => $conversation->id, 'title' => $conversation->title],
            'messages' => array_values(array_map(
                fn(AiMessage $m) => $this->present($m),
                array_filter($messages->toList(), fn($m) => $m instanceof AiMessage),
            )),
        ]);
    }

    /**
     * A message: in a new conversation when none is given. Answers with the messages the turn added.
     *
     * @param \App\Ai\AiClient $client Gateway
     * @return \Cake\Http\Response
     */
    public function ask(AiClient $client): Response
    {
        $this->request->allowMethod(['post']);
        $this->requireOn($client);
        $message = trim((string)$this->request->getData('message'));
        if ($message === '') {
            return $this->json(['error' => __('Write a message first.')], 422);
        }
        $tools = new AssistantTools($client, $this->policy(), $this->userData(), HelpTopics::language());
        $assistant = new Assistant($client, $tools, $this->userId(), I18n::getLocale());
        $id = (string)$this->request->getData('conversation_id');
        $conversation = $id !== '' ? $this->own($id) : $assistant->start($message);
        $added = $assistant->ask($conversation, $message, [
            'title' => (string)$this->request->getData('page_title'),
            'url' => (string)$this->request->getData('page_url'),
        ]);

        return $this->json([
            'conversation' => ['id' => $conversation->id, 'title' => $conversation->title],
            'messages' => array_map(fn($m) => $this->present($m), $added),
        ]);
    }

    /**
     * @param \App\Ai\AiClient $client Gateway
     * @param string $id Conversation id
     * @return \Cake\Http\Response
     */
    public function delete(AiClient $client, string $id): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $this->requireOn($client);
        $this->fetchTable('AiConversations')->deleteOrFail($this->own($id));

        return $this->json(['deleted' => true]);
    }

    /**
     * A stored message as the panel shows it.
     *
     * @param \App\Model\Entity\AiMessage $message Message
     * @return array<string, mixed>
     */
    private function present(AiMessage $message): array
    {
        return match ($message->role) {
            Assistant::USER => ['role' => 'user', 'text' => (string)$message->content],
            Assistant::ANSWER => ['role' => 'assistant', 'html' => (new Markdown(null, 3))->render((string)$message->content)],
            Assistant::TOOL => [
                'role' => 'tool',
                'text' => Assistant::toolLabels()[(string)$message->tool_name] ?? (string)$message->tool_name,
                'detail' => $this->inputSummary((string)$message->tool_input),
                'error' => str_starts_with((string)$message->content, 'Error: '),
                'url' => $this->reviewUrl($message),
                'link' => __('Review the proposal'),
            ],
            default => ['role' => 'notice', 'text' => Assistant::noticeTexts()[(string)$message->content] ?? (string)$message->content],
        };
    }

    /**
     * For a proposal made by a tool: the page to review it.
     *
     * @param \App\Model\Entity\AiMessage $message Tool message
     * @return string|null
     */
    private function reviewUrl(AiMessage $message): ?string
    {
        if (!str_starts_with((string)$message->tool_name, 'propose_')) {
            return null;
        }
        $result = json_decode((string)$message->content, true);

        return is_array($result) && is_string($result['review_url'] ?? null) ? $result['review_url'] : null;
    }

    /**
     * A tool's input in a few words: its values.
     *
     * @param string $json Input as JSON
     * @return string
     */
    private function inputSummary(string $json): string
    {
        $input = json_decode($json, true);
        if (!is_array($input)) {
            return '';
        }
        $values = array_filter(array_map(fn($value) => is_scalar($value) ? (string)$value : '', $input), fn($value) => $value !== '');

        return mb_strimwidth(implode(' · ', $values), 0, 80, '…');
    }

    /**
     * @param \App\Ai\AiClient $client Gateway
     * @return void
     */
    private function requireOn(AiClient $client): void
    {
        if (!$client->isEnabled(Assistant::CATEGORY) || $this->userData() === null) {
            throw new NotFoundException();
        }
    }

    /**
     * @param string $id Conversation id
     * @return \App\Model\Entity\AiConversation
     */
    private function own(string $id): AiConversation
    {
        $conversation = $this->fetchTable('AiConversations')->find()->where(['id' => (int)$id, 'user_id' => $this->userId()])->first();
        if (!$conversation instanceof AiConversation) {
            throw new NotFoundException();
        }

        return $conversation;
    }

    /**
     * @return string
     */
    private function userId(): string
    {
        return (string)($this->userData()['id'] ?? '');
    }

    /**
     * @param array<string, mixed> $data Data
     * @param int $status HTTP status
     * @return \Cake\Http\Response
     */
    private function json(array $data, int $status = 200): Response
    {
        return $this->response->withStatus($status)->withType('application/json')->withStringBody((string)json_encode($data));
    }
}
