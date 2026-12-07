<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Document;
use App\Model\Table\AttachmentsTable;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Files attached to documents: served to whoever may read the document, added and removed by
 * whoever may edit it.
 */
class AttachmentsController extends AppController
{
    /**
     * Controllers of the document types, for links back.
     */
    private const CONTROLLERS = [
        'ReferenceDocuments' => 'References',
        'LearningObjects' => 'LearningObjects',
        'LearningActivities' => 'LearningActivities',
        'Exams' => 'Exams',
        'Courses' => 'Courses',
        'Curricula' => 'Curricula',
        'ExternalTrainings' => 'ExternalTrainings',
        'StaffingProcesses' => 'StaffingProcesses',
    ];

    /**
     * The file, after an access check on its document. Images and PDF show in the browser; other
     * types download. Nothing served here can run in the page.
     *
     * @param string $id Attachment id
     * @return \Cake\Http\Response
     */
    public function view(string $id): Response
    {
        $attachment = $this->table()->get($id);
        $document = $this->owner($attachment);
        if (!$this->policy()->canReadDocument($this->userData(), (string)$attachment->get('source'), $document->unitIds())) {
            throw new ForbiddenException();
        }
        $path = AttachmentsTable::path($attachment);
        if (!is_file($path)) {
            throw new NotFoundException();
        }
        $inline = AttachmentsTable::TYPES[(string)$attachment->get('media_type')] ?? false;

        return $this->response
            ->withFile($path, ['download' => !$inline, 'name' => (string)$attachment->get('filename')])
            ->withType((string)$attachment->get('media_type'))
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox")
            ->withHeader('Cache-Control', 'private, max-age=3600');
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $this->request->allowMethod(['post']);
        $source = (string)$this->request->getData('source');
        $id = (int)$this->request->getData('foreign_key');
        if (!isset(self::CONTROLLERS[$source])) {
            throw new NotFoundException();
        }
        $document = $this->document($source, $id);
        $this->requireEdit($document);
        $file = $this->request->getData('file');
        if (!$file instanceof UploadedFileInterface) {
            $this->Flash->error(__('Choose a file.'));
        } else {
            $attachment = $this->table()->store($file, $source, $id, (string)$this->request->getData('description'));
            if ($attachment->getErrors()) {
                $errors = $attachment->getErrors();
                $first = current($errors);
                $this->Flash->error(is_array($first) ? (string)current($first) : __('The file could not be attached.'));
            } else {
                $this->Flash->success(__('{0} attached. Point to it in the text as attachment:{0}', $attachment->get('filename')));
            }
        }

        return $this->redirect(['controller' => self::CONTROLLERS[$source], 'action' => 'view', $id, '#' => 'attachments']);
    }

    /**
     * @param string $id Attachment id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $attachment = $this->table()->get($id);
        $this->requireEdit($this->owner($attachment));
        $this->table()->deleteOrFail($attachment);
        $this->Flash->success(__('{0} removed.', $attachment->get('filename')));

        return $this->redirect([
            'controller' => self::CONTROLLERS[(string)$attachment->get('source')],
            'action' => 'view',
            $attachment->get('foreign_key'),
            '#' => 'attachments',
        ]);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $attachment Attachment
     * @return \App\Model\Entity\Document
     */
    private function owner(EntityInterface $attachment): Document
    {
        return $this->document((string)$attachment->get('source'), (int)$attachment->get('foreign_key'));
    }

    /**
     * @param string $source Table alias
     * @param int $id Document id
     * @return \App\Model\Entity\Document
     */
    private function document(string $source, int $id): Document
    {
        if (!isset(self::CONTROLLERS[$source])) {
            throw new NotFoundException();
        }
        $document = $this->fetchTable($source)->get($id, contain: ['Units']);
        assert($document instanceof Document);

        return $document;
    }

    /**
     * @param \App\Model\Entity\Document $document Document
     * @return void
     */
    private function requireEdit(Document $document): void
    {
        if (!$this->policy()->canEditCourseware($this->userData(), $document->unitIds())) {
            throw new ForbiddenException();
        }
    }

    /**
     * @return \App\Model\Table\AttachmentsTable
     */
    private function table(): AttachmentsTable
    {
        /** @var \App\Model\Table\AttachmentsTable */
        return $this->fetchTable('Attachments');
    }
}
