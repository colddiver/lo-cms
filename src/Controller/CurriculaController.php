<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Ai\AiUnavailableException;
use App\I18n\Locales;
use App\Model\Entity\Curriculum;
use App\Model\Entity\CurriculumItem;
use App\Model\Entity\Document;
use App\Service\Curricula\Coverage;
use App\Service\Curricula\CurriculumAssistant;
use App\Service\Curricula\CurriculumOutline;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Cake\I18n\I18n;
use Locale;

/**
 * Curricula: the competency table a curriculum leads to, its outline (groups, staffing processes,
 * external training and courses) and how that outline covers the table. Open to every reader;
 * written by instructors of their units.
 */
class CurriculaController extends DocumentsController
{
    protected string $revisionsTable = 'Curricula';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Curriculum');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('Curricula');
    }

    /**
     * @inheritDoc
     */
    public static function helpSlug(): string
    {
        return 'curricula-and-coverage';
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return [
            'description' => [__('Description'), 'all', __('Who the curriculum is for and what it qualifies them to do.')],
            'maintenance' => [
                __('Maintaining the competencies'),
                'all',
                __('How the competencies are kept up: refreshers, drills, recertification and how often.'),
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return ['competency_table_id', 'curriculum_items'];
    }

    /**
     * @inheritDoc
     */
    protected function associated(): array
    {
        return ['CurriculumItems'];
    }

    /**
     * @inheritDoc
     */
    protected function viewContain(): array
    {
        return [
            'CompetencyTables',
            'CurriculumItems' => ['StaffingProcesses', 'ExternalTrainings', 'Courses'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function listContain(): array
    {
        return ['CompetencyTables'];
    }

    /**
     * @inheritDoc
     */
    protected function viewData(Document $document, bool $instructor): void
    {
        assert($document instanceof Curriculum);
        $this->set('outline', new CurriculumOutline($document));
        $this->set('coverage', new Coverage($document));
    }

    /**
     * @inheritDoc
     */
    protected function formData(Document $document): void
    {
        assert($document instanceof Curriculum);
        $tables = $this->fetchTable('CompetencyTables')->find()->orderByAsc('CompetencyTables.title');
        $tables->where(['OR' => ['CompetencyTables.active' => true, 'CompetencyTables.id' => (int)$document->get('competency_table_id')]]);
        $this->set('tableOptions', $tables->all()->combine('id', 'title')->toArray());

        $items = (array)$document->get('curriculum_items');
        $options = [];
        $labels = [];
        foreach (CurriculumItem::RECORDS as $type => [$field, $alias]) {
            $table = $this->fetchTable($alias);
            $label = $type === CurriculumItem::COURSE
                ? fn($record) => $record->get('code') . ' – ' . $record->get('title')
                : fn($record) => (string)$record->get('title');
            $order = $type === CurriculumItem::COURSE ? $alias . '.code' : $alias . '.title';
            $options[$type] = $table->find()->where([$alias . '.active' => true])->orderByAsc($order)->all()->combine('id', $label)->toArray();
            // Records already in the outline keep their label even when retired.
            $chosen = array_values(array_diff(
                array_filter(array_map(fn($item) => (int)$item->get($field), $items)),
                array_keys($options[$type]),
            ));
            $labels[$type] = $options[$type] + ($chosen ? $table->find()->where([$alias . '.id IN' => $chosen])->all()->combine('id', $label)->toArray() : []);
        }
        $this->set('recordOptions', $options);
        $this->set('outlineLabels', $labels);
        $this->set('aiDrafting', (new CurriculumAssistant(AiClient::fromSettings()))->isEnabled());
    }

    /**
     * AI: draft a qualification process from the chosen competency table (JSON). Nothing is
     * saved: the outline fills the editor.
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string|null $id Curriculum id
     * @return \Cake\Http\Response
     */
    public function draftQualification(AiClient $client, ?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        if ($id !== null) {
            $this->requireEdit($this->Documents->get($id, contain: ['Units']));
        } elseif (!$this->policy()->canCreateCourseware($this->userData())) {
            throw new ForbiddenException();
        }
        $tableId = (int)$this->request->getData('competency_table_id');
        if ($tableId <= 0 || !$this->fetchTable('CompetencyTables')->exists(['id' => $tableId])) {
            return $this->json(['error' => __('Choose the competency table first.')], 422);
        }
        $locale = (string)($this->request->getData('reference_locale') ?: I18n::getLocale());
        $language = Locale::getDisplayName(Locales::isActive($locale) ? $locale : Locales::default(), 'en');
        try {
            return $this->json((new CurriculumAssistant($client))->draftQualification($tableId, $language, $id === null ? null : (int)$id));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }
}
