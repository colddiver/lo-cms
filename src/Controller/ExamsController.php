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
 * Exams: learner copy, answer sheet, answer key, marking guide, and the sub-competencies assessed.
 */
class ExamsController extends DocumentsController
{
    protected string $revisionsTable = 'Exams';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Exam');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('Exams');
    }

    /**
     * @inheritDoc
     */
    public static function helpSlug(): string
    {
        return 'exams';
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return [
            'learner_copy' => [__('Learner copy'), 'all', __('The questions and tasks, as learners receive them.')],
            'answer_sheet' => [__('Answer sheet'), 'all', __('Where learners write their answers, if separate.')],
            'answer_key' => [__('Answer key'), 'all', __('The expected answers.')],
            'marking_guide' => [__('Marking guide'), 'all', __('How to mark: criteria, points, what passes.')],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return ['competencies'];
    }

    /**
     * @inheritDoc
     */
    protected function associated(): array
    {
        return ['Competencies'];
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
    protected function formData(Document $document): void
    {
        $chosen = array_map(fn($c) => (int)$c->get('id'), (array)$document->get('competencies'));
        $this->set('competencyOptions', $this->competencies()->pickerOptions(true, $chosen));
        $this->set('aiDrafting', (new CoursewareAssistant(AiClient::fromSettings()))->isEnabled('Exams'));
    }

    /**
     * AI: draft items for the chosen sub-competencies (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string|null $id Exam id
     * @return \Cake\Http\Response
     */
    public function draftItems(AiClient $client, ?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        if ($id !== null) {
            $this->requireEdit($this->Documents->get($id, contain: ['Units']));
        } elseif (!$this->policy()->canCreateCourseware($this->userData())) {
            throw new ForbiddenException();
        }
        $ids = array_values(array_filter(array_map('intval', (array)$this->request->getData('competencies'))));
        $competencies = $ids ? $this->competencies()->find()->contain(['Verbs' => ['VerbDomains']])
            ->where(['Competencies.id IN' => $ids, 'Competencies.level' => CompetenciesTable::SUB])->orderByAsc('lft')->all()->toList() : [];
        if (!$competencies) {
            return $this->json(['error' => __('Choose the sub-competencies the exam assesses first.')], 422);
        }
        $locale = (string)$this->request->getData('reference_locale');
        try {
            return $this->json((new CoursewareAssistant($client))->draftExamItems(
                $competencies,
                Locale::getDisplayName(Locales::isActive($locale) ? $locale : Locales::default(), 'en'),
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
