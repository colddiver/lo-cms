<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;

/**
 * Edit lock heartbeat (JSON): renew while an editor is open, release on leave.
 */
class LocksController extends AppController
{
    /**
     * @return \Cake\Http\Response
     */
    public function renew(): Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Table\EditLocksTable $locks */
        $locks = $this->fetchTable('EditLocks');
        $held = $locks->acquire(
            (string)$this->request->getData('source'),
            (string)$this->request->getData('key'),
            (string)$this->request->getAttribute('identity')->getIdentifier(),
        );
        $body = $held === null
            ? ['ok' => true, 'message' => '']
            : ['ok' => false, 'message' => __(
                '{0} is editing this record. Your changes cannot be saved until they finish.',
                $held->get('user')?->get('username') ?? __('Someone'),
            )];

        return $this->response->withType('application/json')->withStringBody((string)json_encode($body));
    }

    /**
     * @return \Cake\Http\Response
     */
    public function release(): Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Table\EditLocksTable $locks */
        $locks = $this->fetchTable('EditLocks');
        $locks->release(
            (string)$this->request->getData('source'),
            (string)$this->request->getData('key'),
            (string)$this->request->getAttribute('identity')->getIdentifier(),
        );

        return $this->response->withType('application/json')->withStringBody('{"ok":true}');
    }
}
