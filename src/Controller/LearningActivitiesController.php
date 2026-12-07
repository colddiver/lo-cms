<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Ai\AiUnavailableException;
use App\I18n\Locales;
use App\Model\Entity\Document;
use App\Model\Table\LookupsTable;
use App\Service\Courseware\CoursewareAssistant;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Locale;

/**
 * Learning activities: how learning objects are taught and practised.
 */
class LearningActivitiesController extends DocumentsController
{
    protected string $revisionsTable = 'LearningActivities';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Learning activity');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('Learning activities');
    }

    /**
     * @inheritDoc
     */
    public static function helpSlug(): string
    {
        return 'learning-activities';
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return [
            'aim' => [__('Aim'), 'all', __('What the activity achieves, in a sentence or two.')],
            'instructor_information' => [__('Instructor information'), 'all', __('How to run it: setting up, steps, timing, debriefing.')],
            'workbook_information' => [__('Learner workbook information'), 'all', __('What learners do and fill in.')],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return ['performance_environment_id', 'delivery_minutes', 'strategies', 'resources', 'learning_activity_objects'];
    }

    /**
     * @inheritDoc
     */
    protected function associated(): array
    {
        return ['Strategies', 'Resources', 'LearningActivityObjects'];
    }

    /**
     * @inheritDoc
     */
    protected function viewContain(): array
    {
        return [
            'PerformanceEnvironments',
            'Strategies' => ['ParentLookups'],
            'Resources',
            'LearningActivityObjects' => ['LearningObjects' => ['Competencies' => ['Verbs']]],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function listContain(): array
    {
        return ['PerformanceEnvironments'];
    }

    /**
     * @inheritDoc
     */
    protected function formData(Document $document): void
    {
        $this->set('environmentOptions', $this->fetchTable('PerformanceEnvironments')->find()->where(['active' => true])->orderByAsc('sort_order')
            ->all()->combine('id', fn($e) => $e->get('code') . ' – ' . $e->get('name'))->toArray());
        $lookups = $this->fetchTable('Lookups')->find()->contain(['ParentLookups'])->where(['Lookups.active' => true])->orderByAsc('Lookups.sort_order')->all();
        $strategies = [];
        foreach ($lookups as $lookup) {
            if ($lookup->get('type') === LookupsTable::LEARNING_STRATEGY && $lookup->get('parent_id') !== null) {
                $strategies[(string)$lookup->get('parent_lookup')?->get('name')][$lookup->get('id')] = (string)$lookup->get('name');
            }
        }
        foreach ($lookups as $lookup) {
            $isStrategy = $lookup->get('type') === LookupsTable::LEARNING_STRATEGY && $lookup->get('parent_id') === null;
            if ($isStrategy && !isset($strategies[(string)$lookup->get('name')])) {
                $strategies[(string)$lookup->get('name')][$lookup->get('id')] = (string)$lookup->get('name');
            }
        }
        $this->set('strategyOptions', $strategies);
        $this->set('resourceOptions', $lookups->filter(fn($l) => $l->get('type') === LookupsTable::RESOURCE)->combine('id', 'name')->toArray());
        $objects = $this->fetchTable('LearningObjects')->find()->contain(['Competencies' => ['Verbs']])->where(['LearningObjects.active' => true])
            ->orderByAsc('LearningObjects.title')->all();
        $this->set('learningObjectOptions', $objects->combine('id', fn($o) => $o->get('title') . ' (' . $o->get('competency')?->text . ')')->toArray());
        $chosen = array_map(fn($link) => (int)$link->get('learning_object_id'), (array)$document->get('learning_activity_objects'));
        $this->set('chosenOrder', $chosen);
        $this->set('chosenObjects', $chosen ? $this->fetchTable('LearningObjects')->find('list')->where(['LearningObjects.id IN' => $chosen])->toArray() : []);
        $this->set('aiDrafting', (new CoursewareAssistant(AiClient::fromSettings()))->isEnabled('LearningActivities'));
    }

    /**
     * AI: suggest activities for the chosen learning objects (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @return \Cake\Http\Response
     */
    public function suggest(AiClient $client): Response
    {
        $this->request->allowMethod(['post']);
        if (!$this->policy()->canCreateCourseware($this->userData())) {
            throw new ForbiddenException();
        }
        $ids = array_values(array_filter(array_map('intval', (array)$this->request->getData('learning_objects'))));
        if (!$ids) {
            return $this->json(['error' => __('Choose the learning objects first.')], 422);
        }
        $objects = [];
        $found = $this->fetchTable('LearningObjects')->find()
            ->contain(['Competencies' => ['Verbs' => ['VerbDomains']]])
            ->where(['LearningObjects.id IN' => $ids])
            ->all();
        foreach ($found as $object) {
            $objects[] = ['title' => (string)$object->get('title'), 'competency' => $object->get('competency')];
        }
        $environment = (int)$this->request->getData('performance_environment_id');
        $code = $environment ? (string)$this->fetchTable('PerformanceEnvironments')->get($environment)->get('code') : null;
        $locale = (string)$this->request->getData('reference_locale');
        try {
            return $this->json((new CoursewareAssistant($client))->suggestActivities(
                $objects,
                $code,
                Locale::getDisplayName(Locales::isActive($locale) ? $locale : Locales::default(), 'en'),
            ));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }
}
