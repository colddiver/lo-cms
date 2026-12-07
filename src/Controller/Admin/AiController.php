<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Ai\AiSettings;
use App\Ai\Connection;
use App\Controller\AppController;
use Cake\Http\Response;

/**
 * AI assistance settings (connections, categories, what may be sent) and the run log.
 */
class AiController extends AppController
{
    /**
     * @return \Cake\Http\Response|null
     */
    public function settings(): ?Response
    {
        /** @var \App\Model\Table\SettingsTable $settings */
        $settings = $this->fetchTable('Settings');
        $connections = (array)$settings->getValue('ai.connections', []);
        $categories = (array)$settings->getValue('ai.categories', []);
        $sendable = $settings->getValue('ai.sendable');

        if ($this->request->is(['post', 'put'])) {
            $data = $this->request->getData();
            $newConnections = [];
            for ($n = 1; $n <= AiSettings::MAX_CONNECTIONS; $n++) {
                $row = (array)($data['connections'][$n] ?? []);
                $type = in_array($row['type'] ?? '', [Connection::ANTHROPIC, Connection::OPENAI], true) ? $row['type'] : '';
                $entry = [
                    'name' => trim((string)($row['name'] ?? '')),
                    'type' => $type,
                    'endpoint' => trim((string)($row['endpoint'] ?? '')),
                    'model' => trim((string)($row['model'] ?? '')),
                    'key_enc' => $connections[$n]['key_enc'] ?? null,
                ];
                $key = trim((string)($row['key'] ?? ''));
                if ($key !== '') {
                    $entry['key_enc'] = AiSettings::encrypt($key);
                }
                if (!empty($row['clear_key'])) {
                    $entry['key_enc'] = null;
                }
                $newConnections[$n] = $entry;
            }
            $newCategories = [];
            $newSendable = [];
            foreach (AiSettings::CATEGORIES as $category) {
                $row = (array)($data['categories'][$category] ?? []);
                $newCategories[$category] = [
                    'connection' => ($row['connection'] ?? '') === 'off' ? 'off' : (string)($row['connection'] ?? ''),
                    'model' => trim((string)($row['model'] ?? '')),
                    'timeout' => (int)($row['timeout'] ?? 0) ?: null,
                    'max_tokens' => (int)($row['max_tokens'] ?? 0) ?: null,
                    'max_input_chars' => (int)($row['max_input_chars'] ?? 0) ?: null,
                ];
                $newSendable[$category] = array_values(array_intersect(AiSettings::SOURCES, (array)($data['sendable'][$category] ?? [])));
            }
            $settings->setValue('ai.connections', $newConnections);
            $settings->setValue('ai.categories', $newCategories);
            $settings->setValue('ai.sendable', $newSendable);
            $this->Flash->success(__('AI settings saved. Run "bin/cake ai check" on the server to test the connections.'));

            return $this->redirect(['action' => 'settings']);
        }

        $resolved = AiSettings::load();
        $this->set(compact('connections', 'categories'));
        // Until an administrator decides, everything but exams may be sent (AiSettings::maySend()).
        $defaultSendable = array_fill_keys(AiSettings::CATEGORIES, array_values(array_diff(AiSettings::SOURCES, ['Exams'])));
        $this->set('sendable', is_array($sendable) ? $sendable : $defaultSendable);
        $this->set('resolved', $resolved);

        return null;
    }

    /**
     * The run log: one row per call, failures included.
     *
     * @return void
     */
    public function runs(): void
    {
        $runs = $this->fetchTable('AiRuns');
        $query = $runs->find()->contain(['Users'])->orderByDesc('AiRuns.id');
        $this->set('runs', $this->paginate($query, ['limit' => 50]));
        $this->set('totals', $runs->find()
            ->select([
                'category',
                'calls' => $runs->find()->func()->count('*'),
                'input' => $runs->find()->func()->sum('input_tokens'),
                'output' => $runs->find()->func()->sum('output_tokens'),
            ])
            ->groupBy(['category'])
            ->disableHydration()
            ->all());
    }
}
