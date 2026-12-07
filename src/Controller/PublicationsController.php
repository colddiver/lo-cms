<?php
declare(strict_types=1);

namespace App\Controller;

use App\I18n\Locales;
use App\Model\Entity\Publication;
use App\Model\Table\PublicationsTable;
use App\Service\Publications\Publisher;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Utility\Text;
use Throwable;

/**
 * The manuals of a course: generated from the course page, read and downloaded here, with the
 * bill of material of each. Who may do what is App\Policy\AccessPolicy's: drafts for instructors
 * of the course's units and publishers, official releases by publishers.
 */
class PublicationsController extends AppController
{
    /**
     * Controllers of the documents a bill of material lists.
     */
    public const CONTROLLERS = [
        'Courses' => 'Courses',
        'LearningActivities' => 'LearningActivities',
        'LearningObjects' => 'LearningObjects',
        'Exams' => 'Exams',
        'ReferenceDocuments' => 'References',
    ];

    private PublicationsTable $Publications;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $table = $this->fetchTable('Publications');
        assert($table instanceof PublicationsTable);
        $this->Publications = $table;
    }

    /**
     * Generate a manual.
     *
     * @param string $courseId Course
     * @return \Cake\Http\Response|null
     */
    public function add(string $courseId): ?Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Entity\Course $course */
        $course = $this->fetchTable('Courses')->get($courseId, contain: ['Units']);
        $type = (string)$this->request->getData('type');
        $release = (string)$this->request->getData('release');
        $locale = (string)$this->request->getData('locale');
        if (!in_array($type, Publication::TYPES, true) || !in_array($release, Publication::RELEASES, true) || !Locales::isActive($locale)) {
            $this->Flash->error(__('Choose a manual, a release and a language.'));

            return $this->redirect(['controller' => 'Courses', 'action' => 'view', $courseId, '#' => 'publications']);
        }
        $user = $this->userData();
        if (!$this->policy()->canGeneratePublication($user, $release, $course->unitIds())) {
            throw new ForbiddenException();
        }
        try {
            $publication = (new Publisher())->publish((int)$course->id, $type, $release, $locale, isset($user['id']) ? (string)$user['id'] : null);
        } catch (Throwable $e) {
            $this->log('Publication failed: ' . $e->getMessage());
            $this->Flash->error(__('The manual could not be generated. The error is in the server log.'));

            return $this->redirect(['controller' => 'Courses', 'action' => 'view', $courseId, '#' => 'publications']);
        }
        $name = Publication::typeNames()[$type];
        if ($publication->warnings) {
            $this->Flash->warning(__('{0} generated, with {1} warning(s): see below.', $name, count($publication->warnings)));
        } else {
            $this->Flash->success(__('{0} generated.', $name));
        }

        return $this->redirect(['action' => 'view', $publication->id]);
    }

    /**
     * A publication: what it is, its warnings and its bill of material.
     *
     * @param string $id Publication
     * @return void
     */
    public function view(string $id): void
    {
        $publication = $this->load($id);
        $user = $this->userData();
        $creator = null;
        if ($publication->created_by !== null && $user !== null) {
            $creator = $this->fetchTable('Users')->find()->select(['username', 'first_name', 'last_name'])
                ->where(['id' => $publication->created_by])->first();
        }
        $course = $publication->course;
        assert($course !== null);
        $this->set('publication', $publication);
        $this->set('creator', $creator);
        $this->set('canDelete', $publication->isDraft()
            && $this->policy()->canGeneratePublication($user, Publication::DRAFT, $course->unitIds()));
        $this->set('signedIn', $user !== null);
    }

    /**
     * The PDF.
     *
     * @param string $id Publication
     * @return \Cake\Http\Response
     */
    public function download(string $id): Response
    {
        $publication = $this->load($id);
        $path = PublicationsTable::path($publication);
        if (!is_file($path)) {
            throw new NotFoundException(__('The file of this publication is missing.'));
        }
        $course = $publication->course;
        assert($course !== null);
        $name = Text::slug(implode(' ', [
            $course->get('code'),
            Publication::typeNames()[$publication->type],
            $publication->locale,
            $publication->isDraft() ? __('draft') : '',
            $publication->id,
        ])) . '.pdf';

        return $this->response
            ->withFile($path, ['download' => (bool)$this->request->getQuery('download'), 'name' => $name])
            ->withType('pdf')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, max-age=3600');
    }

    /**
     * Delete a draft. Official releases are kept.
     *
     * @param string $id Publication
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $publication = $this->load($id);
        $course = $publication->course;
        assert($course !== null);
        if (!$publication->isDraft() || !$this->policy()->canGeneratePublication($this->userData(), Publication::DRAFT, $course->unitIds())) {
            throw new ForbiddenException();
        }
        $this->Publications->deleteOrFail($publication);
        $this->Flash->success(__('Draft deleted.'));

        return $this->redirect(['controller' => 'Courses', 'action' => 'view', $course->id, '#' => 'publications']);
    }

    /**
     * A publication the user may read, with its course and bill of material.
     *
     * @param string $id Publication
     * @return \App\Model\Entity\Publication
     */
    private function load(string $id): Publication
    {
        $publication = $this->Publications->get($id, contain: ['Courses' => ['Units'], 'PublicationItems']);
        $course = $publication->course;
        if ($course === null || !$this->policy()->canReadPublication($this->userData(), $publication->type, $publication->release, $course->unitIds())) {
            throw new ForbiddenException();
        }

        return $publication;
    }
}
