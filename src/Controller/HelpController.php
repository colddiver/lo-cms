<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Help\Figures;
use App\Service\Help\HelpSearch;
use App\Service\Help\HelpTopics;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * The in-app manual (see {@see \App\Service\Help\HelpTopics}).
 *
 * Signed-in users read it; guests too when guest access is on, but only topics for everyone.
 *
 * **A topic the reader may not open is 404, not 403.** Whether a procedure exists is not confirmed
 * to somebody who may not read it, and "not allowed" on a help page reads as a fault.
 */
class HelpController extends AppController
{
    /**
     * Topics folded into another or renamed, by old slug: their addresses redirect, so a link
     * somebody pasted still arrives.
     *
     * @var array<string, string>
     */
    public const MOVED = [];

    private HelpTopics $topics;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->topics = new HelpTopics();
    }

    /**
     * Every topic this reader may open, by section; with `?q=`, the topics that hold those words.
     *
     * @return void
     */
    public function index(): void
    {
        $language = HelpTopics::language();
        $user = $this->reader();
        $query = trim((string)$this->request->getQuery('q', ''));
        $this->set([
            'sections' => $this->topics->forReader($user, $language),
            'query' => $query,
            'words' => HelpSearch::words($query),
            'results' => $query === '' ? [] : (new HelpSearch($this->topics))->search($user, $language, $query),
        ]);
    }

    /**
     * One topic.
     *
     * @param string $slug Slug
     * @return \Cake\Http\Response|null
     */
    public function view(string $slug): ?Response
    {
        if (isset(static::MOVED[$slug])) {
            return $this->redirect(['action' => 'view', static::MOVED[$slug]], 301);
        }
        $user = $this->reader();
        $topic = $this->topics->find($slug);
        $language = HelpTopics::language();
        $rendered = $topic ? $this->topics->render($slug, $language) : null;
        if (!$topic || !$this->topics->mayRead($user, (string)$topic['audience']) || $rendered === null) {
            throw new NotFoundException(__('That help topic does not exist.'));
        }
        $this->set([
            'topic' => $topic,
            'title' => $this->topics->title($slug, $rendered['language']),
            'body' => $rendered['html'],
            'language' => $language,
            'renderedLanguage' => $rendered['language'],
            'siblings' => $this->topics->forReader($user, $language),
        ]);

        return null;
    }

    /**
     * A topic's screenshot, to whoever may read the topic.
     *
     * @param string $slug Slug
     * @param string $file File name, such as `editor.fr.png` (the route pins its shape)
     * @return \Cake\Http\Response
     */
    public function figure(string $slug, string $file): Response
    {
        $topic = $this->topics->find($slug);
        $path = $this->topics->figureDirectory($slug) . basename($file);
        if (!$topic || !$this->topics->mayRead($this->reader(), (string)$topic['audience']) || !Figures::isScreenshot($file) || !is_file($path)) {
            throw new NotFoundException(__('That help topic does not exist.'));
        }

        return $this->response->withFile($path)->withType('png')->withCache('-1 minute', '+1 day');
    }

    /**
     * The signed-in user's data, or null for a guest.
     *
     * @return array<string, mixed>|null
     */
    private function reader(): ?array
    {
        $data = $this->request->getAttribute('identity')?->getOriginalData();
        if ($data === null) {
            return null;
        }

        return is_array($data) ? $data : $data->toArray();
    }
}
