<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Document;
use App\Model\Table\CompetenciesTable;

/**
 * References: shared material that learning objects include instead of copying.
 */
class ReferencesController extends DocumentsController
{
    protected string $revisionsTable = 'ReferenceDocuments';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Reference');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('References');
    }

    /**
     * @inheritDoc
     */
    public static function helpSlug(): string
    {
        return 'references';
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return ['content' => [__('Content'), 'all', __('Shown inside each learning object that includes it, without its own title.')]];
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return ['competency_id'];
    }

    /**
     * @inheritDoc
     */
    protected function viewContain(): array
    {
        return ['Competencies' => ['Verbs']];
    }

    /**
     * @inheritDoc
     */
    protected function viewData(Document $document, bool $instructor): void
    {
        $this->set('usedBy', $this->fetchTable('LearningObjects')->find()
            ->innerJoinWith('LearningObjectReferences', fn($q) => $q->where(['LearningObjectReferences.reference_document_id' => $document->id]))
            ->orderByAsc('LearningObjects.title')
            ->all()
            ->toList());
        $competency = $document->get('competency_id');
        $this->set('competencyPath', $competency ? $this->competencies()->pathTexts((int)$competency) : []);
    }

    /**
     * @inheritDoc
     */
    protected function formData(Document $document): void
    {
        $keep = $document->get('competency_id') ? [(int)$document->get('competency_id')] : [];
        $this->set('competencyOptions', $this->competencies()->pickerOptions(false, $keep));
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
