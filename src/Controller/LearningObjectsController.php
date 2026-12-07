<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Ai\AiUnavailableException;
use App\I18n\Locales;
use App\Model\Entity\Document;
use App\Model\Table\CompetenciesTable;
use App\Service\Courseware\CoursewareAssistant;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Locale;

/**
 * Learning objects: one sub-competency each, with reference, instructor and learner workbook
 * information, and the references they include.
 */
class LearningObjectsController extends DocumentsController
{
    protected string $revisionsTable = 'LearningObjects';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Learning object');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('Learning objects');
    }

    /**
     * @inheritDoc
     */
    public static function helpSlug(): string
    {
        return 'learning-objects';
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return [
            'reference_information' => [__('Reference information'), 'all', __('What learners read to acquire the competency: the Reference Manual.')],
            'instructor_information' => [__('Instructor information'), 'instructor', __('How to teach it and check it was acquired: the Instructor Manual.')],
            'workbook_information' => [__('Learner workbook information'), 'instructor', __('Exercises for learners: the Learner Workbook.')],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return ['competency_id', 'learning_object_references'];
    }

    /**
     * @inheritDoc
     */
    protected function associated(): array
    {
        return ['LearningObjectReferences'];
    }

    /**
     * @inheritDoc
     */
    protected function viewContain(): array
    {
        return [
            'Competencies' => ['Verbs' => ['VerbDomains']],
            'LearningObjectReferences' => ['ReferenceDocuments'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function listContain(): array
    {
        return ['Competencies' => ['Verbs']];
    }

    /**
     * @inheritDoc
     */
    protected function viewData(Document $document, bool $instructor): void
    {
        $this->set('competencyPath', $this->competencies()->pathTexts((int)$document->get('competency_id')));
        $references = [];
        $files = [];
        foreach ((array)$document->get('learning_object_references') as $link) {
            $reference = $link->get('reference_document');
            if ($reference !== null && $reference->get('active')) {
                $references[] = $reference;
                $files[$reference->id] = $this->attachments()->forDocument('ReferenceDocuments', (int)$reference->id)->all()->toList();
            }
        }
        $this->set('includedReferences', $references);
        $this->set('referenceAttachments', $files);
        $units = $this->policy()->readableUnits($this->userData());
        $activities = [];
        if ($units === null || $units !== []) {
            $query = $this->fetchTable('LearningActivities')->find('listing', retired: true, units: $units)
                ->innerJoinWith('LearningActivityObjects', fn($q) => $q->where(['LearningActivityObjects.learning_object_id' => $document->id]));
            $activities = $query->all()->toList();
        }
        $this->set('usedBy', $activities);
    }

    /**
     * @inheritDoc
     */
    protected function formData(Document $document): void
    {
        $keep = $document->get('competency_id') ? [(int)$document->get('competency_id')] : [];
        $this->set('competencyOptions', $this->competencies()->pickerOptions(true, $keep));
        $references = $this->fetchTable('ReferenceDocuments');
        $this->set('referenceOptions', $references->find('list')
            ->where(['ReferenceDocuments.active' => true])
            ->orderByAsc('ReferenceDocuments.title')
            ->toArray());
        $chosen = array_map(fn($link) => (int)$link->get('reference_document_id'), (array)$document->get('learning_object_references'));
        $this->set('chosenReferences', $chosen ? $references->find('list')->where(['ReferenceDocuments.id IN' => $chosen])->toArray() : []);
        $this->set('chosenOrder', $chosen);
        $this->set('aiDrafting', (new CoursewareAssistant(AiClient::fromSettings()))->isEnabled('LearningObjects'));
    }

    /**
     * AI: draft the three texts from the sub-competency and included references (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string|null $id Learning object id (none while creating)
     * @return \Cake\Http\Response
     */
    public function draft(AiClient $client, ?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        $attachments = [];
        if ($id !== null) {
            $this->requireEdit($this->Documents->get($id, contain: ['Units']));
            $attachments = $this->attachments()->forDocument('LearningObjects', (int)$id)->all()->extract('filename')->toList();
        } elseif (!$this->policy()->canCreateCourseware($this->userData())) {
            throw new ForbiddenException();
        }
        $competencyId = (int)$this->request->getData('competency_id');
        $competency = $this->competencies()->find()->contain(['Verbs' => ['VerbDomains']])
            ->where(['Competencies.id' => $competencyId, 'Competencies.level' => CompetenciesTable::SUB])->first();
        if ($competency === null) {
            return $this->json(['error' => __('Choose the sub-competency first.')], 422);
        }
        $ids = array_values(array_filter(array_map('intval', (array)$this->request->getData('references'))));
        $references = [];
        if ($ids) {
            foreach ($this->fetchTable('ReferenceDocuments')->find()->where(['ReferenceDocuments.id IN' => $ids])->all() as $reference) {
                $references[] = ['title' => (string)$reference->get('title'), 'content' => (string)$reference->get('content')];
            }
        }
        $path = $this->competencies()->pathTexts($competencyId);
        array_pop($path);
        $locale = (string)$this->request->getData('reference_locale');
        try {
            return $this->json((new CoursewareAssistant($client))->draftLearningObject(
                $competency,
                $path,
                $references,
                (string)$this->request->getData('title'),
                Locale::getDisplayName(Locales::isActive($locale) ? $locale : Locales::default(), 'en'),
                $attachments,
                $id === null ? null : (int)$id,
            ));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * @return \App\Model\Table\CompetenciesTable
     */
    private function competencies(): CompetenciesTable
    {
        /** @var \App\Model\Table\CompetenciesTable */
        return $this->fetchTable('Competencies');
    }
}
