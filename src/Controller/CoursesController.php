<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\Ai\AiUnavailableException;
use App\I18n\Duration;
use App\I18n\Locales;
use App\Model\Entity\Course;
use App\Model\Entity\Document;
use App\Model\Entity\Publication;
use App\Service\Courses\CourseAssistant;
use App\Service\Courses\CourseOutline;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Cake\I18n\I18n;
use Locale;

/**
 * Courses: their texts, prerequisites, exams and outline. Everyone who may read sees a course, its
 * outline and its prerequisites; the training standards, the schedule, the exams and links to
 * learning activities are for instructors of its units.
 */
class CoursesController extends DocumentsController
{
    protected string $revisionsTable = 'Courses';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Course');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('Courses');
    }

    /**
     * @inheritDoc
     */
    public static function helpSlug(): string
    {
        return 'courses-and-outlines';
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return [
            'introduction' => [__('Introduction'), 'all', __('What the course is about and who it is for.')],
            'summary' => [__('Summary'), 'all', __('What learners will be able to do at the end.')],
            'course_standards' => [
                __('Course standards'),
                'all',
                __('For learners: prerequisites, pass or fail criteria, number of exams, theory and practice ratio.'),
            ],
            'training_standards' => [__('Course training standards'), 'instructor', __('Qualifying bodies, instructor qualifications, client.')],
            'schedule' => [__('Schedule'), 'instructor', __('When each part of the outline is given.')],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return ['code', 'duration_minutes', 'prerequisites', 'course_exams', 'course_outline_items'];
    }

    /**
     * @inheritDoc
     */
    protected function associated(): array
    {
        return ['Prerequisites', 'CourseExams', 'CourseOutlineItems'];
    }

    /**
     * @inheritDoc
     */
    protected function viewContain(): array
    {
        return [
            'Prerequisites',
            'CourseExams' => ['Exams' => ['Competencies' => ['Verbs']]],
            'CourseOutlineItems' => [
                'LearningActivities' => ['PerformanceEnvironments'],
                'LearningObjects' => ['Competencies' => ['Verbs' => ['VerbDomains']]],
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function viewData(Document $document, bool $instructor): void
    {
        assert($document instanceof Course);
        $outline = new CourseOutline($document);
        $this->set('outline', $outline);
        $this->set('requiredBy', $this->Documents->find()
            ->innerJoinWith('Prerequisites', fn($q) => $q->where(['Prerequisites.id' => $document->id]))
            ->orderByAsc('Courses.code')
            ->all()
            ->toList());
        $assistant = new CourseAssistant(AiClient::fromSettings());
        $this->set('aiAnalysis', $instructor && $assistant->isEnabled(CourseAssistant::ANALYSIS));

        $user = $this->userData();
        $units = $document->unitIds();
        /** @var \App\Model\Table\PublicationsTable $publications */
        $publications = $this->fetchTable('Publications');
        $this->set('publications', array_values(array_filter(
            $publications->forCourse((int)$document->id),
            fn(Publication $p) => $this->policy()->canReadPublication($user, $p->type, $p->release, $units),
        )));
        $this->set('releaseChoices', array_values(array_filter(
            Publication::RELEASES,
            fn(string $release) => $this->policy()->canGeneratePublication($user, $release, $units),
        )));
    }

    /**
     * @inheritDoc
     */
    protected function formData(Document $document): void
    {
        $activities = $this->fetchTable('LearningActivities')->find()
            ->contain(['PerformanceEnvironments', 'LearningActivityObjects'])
            ->where(['LearningActivities.active' => true])
            ->orderByAsc('LearningActivities.title')
            ->all();
        $activityOptions = [];
        $activityObjects = [];
        foreach ($activities as $activity) {
            $details = array_filter([
                (string)$activity->get('performance_environment')?->get('code'),
                $activity->get('delivery_minutes') !== null ? __('{0} min', $activity->get('delivery_minutes')) : '',
            ]);
            $activityOptions[$activity->get('id')] = $activity->get('title') . ($details ? ' (' . implode(', ', $details) . ')' : '');
            $links = (array)$activity->get('learning_activity_objects');
            $activityObjects[$activity->get('id')] = array_map(fn($l) => (int)$l->get('learning_object_id'), $links);
        }
        $objects = $this->fetchTable('LearningObjects')->find()->contain(['Competencies' => ['Verbs']])
            ->where(['LearningObjects.active' => true])->orderByAsc('LearningObjects.title')->all();
        $objectOptions = $objects->combine('id', fn($o) => $o->get('title') . ' (' . $o->get('competency')?->text . ')')->toArray();

        // Records already in the outline keep their label even when retired.
        $items = (array)$document->get('course_outline_items');
        $missing = fn(string $field, array $known) => array_values(array_diff(
            array_filter(array_map(fn($i) => (int)$i->get($field), $items)),
            array_keys($known),
        ));
        $labels = ['learning_activity_id' => $activityOptions, 'learning_object_id' => $objectOptions];
        foreach (['learning_activity_id' => 'LearningActivities', 'learning_object_id' => 'LearningObjects'] as $field => $table) {
            $ids = $missing($field, $labels[$field]);
            if ($ids) {
                $labels[$field] += $this->fetchTable($table)->find('list')->where([$table . '.id IN' => $ids])->toArray();
            }
        }
        $this->set('activityOptions', $activityOptions);
        $this->set('activityObjects', $activityObjects);
        $this->set('objectOptions', $objectOptions);
        $this->set('outlineLabels', $labels);

        $exams = $this->fetchTable('Exams');
        $this->set('examOptions', $exams->find('list')->where(['Exams.active' => true])->orderByAsc('Exams.title')->toArray());
        $chosen = array_map(fn($link) => (int)$link->get('exam_id'), (array)$document->get('course_exams'));
        $this->set('chosenExamOrder', $chosen);
        $this->set('chosenExams', $chosen ? $exams->find('list')->where(['Exams.id IN' => $chosen])->toArray() : []);

        $courses = $this->Documents->find()->where(['Courses.active' => true])->orderByAsc('Courses.code');
        if (!$document->isNew()) {
            $courses->where(['Courses.id !=' => $document->id]);
        }
        $this->set('prerequisiteOptions', $courses->all()->combine('id', fn($c) => $c->get('code') . ' – ' . $c->get('title'))->toArray());
        $assistant = new CourseAssistant(AiClient::fromSettings());
        $this->set('aiDrafting', $assistant->isEnabled(CourseAssistant::DRAFTING));
    }

    /**
     * AI: propose an outline from the course's learning objects, or from those the author picked (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string|null $id Course id
     * @return \Cake\Http\Response
     */
    public function proposeOutline(AiClient $client, ?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        $this->requireWrite($id);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$this->request->getData('learning_objects')))));
        if (!$ids) {
            return $this->json(['error' => __('Put learning objects in the outline first, or pick some to start from.')], 422);
        }
        $minutes = (int)$this->request->getData('duration_minutes');
        try {
            return $this->json((new CourseAssistant($client))->proposeOutline(
                $ids,
                $minutes > 0 ? $minutes : null,
                $this->language(),
                $id === null ? null : (int)$id,
            ));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * AI: draft the introduction, summary and course standards from the outline (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string|null $id Course id
     * @return \Cake\Http\Response
     */
    public function draftTexts(AiClient $client, ?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        $this->requireWrite($id);
        $outline = CourseOutline::fromPost((array)$this->request->getData('course_outline_items'));
        if ($outline->learningObjectIds() === []) {
            return $this->json(['error' => __('Put learning objects in the outline first.')], 422);
        }
        $exams = array_values(array_filter(array_map('intval', array_column((array)$this->request->getData('course_exams'), 'exam_id'))));
        try {
            return $this->json((new CourseAssistant($client))->draftTexts(
                (string)$this->request->getData('title'),
                $outline,
                $exams,
                $this->language(),
                $id === null ? null : (int)$id,
            ));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * AI: when the outline does not fit the planned duration, by how much and the options (JSON).
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string $id Course id
     * @return \Cake\Http\Response
     */
    public function checkTimeframe(AiClient $client, string $id): Response
    {
        $this->request->allowMethod(['post']);
        $course = $this->loadForAnalysis($id);
        try {
            $result = (new CourseAssistant($client))->checkTimeframe($course, new CourseOutline($course), $this->language());
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
        foreach (['planned', 'delivered', 'excess'] as $key) {
            $result[$key . '_text'] = $result[$key] === null ? '' : Duration::format((int)$result[$key]);
        }
        foreach ($result['options'] as $i => $option) {
            $result['options'][$i]['minutes_text'] = Duration::format((int)$option['minutes']);
        }

        return $this->json($result);
    }

    /**
     * AI: does the course teach and assess each competency at the level of its verb and
     * environment (JSON)?
     *
     * @param \App\Ai\AiClient $client Gateway
     * @param string $id Course id
     * @return \Cake\Http\Response
     */
    public function checkAlignment(AiClient $client, string $id): Response
    {
        $this->request->allowMethod(['post']);
        $course = $this->loadForAnalysis($id);
        try {
            return $this->json((new CourseAssistant($client))->checkAlignment($course, new CourseOutline($course), $this->language()));
        } catch (AiUnavailableException $e) {
            return $this->json(['error' => $e->userMessage()], 503);
        }
    }

    /**
     * @param string $id Course id
     * @return \App\Model\Entity\Course
     */
    private function loadForAnalysis(string $id): Course
    {
        $course = $this->Documents->get($id, contain: array_merge(['Units'], $this->viewContain()));
        assert($course instanceof Course);
        if (!$this->policy()->canReadInstructorContent($this->userData(), $course->unitIds())) {
            throw new ForbiddenException();
        }

        return $course;
    }

    /**
     * @param string|null $id Course id, or null while creating
     * @return void
     */
    private function requireWrite(?string $id): void
    {
        if ($id !== null) {
            $this->requireEdit($this->Documents->get($id, contain: ['Units']));
        } elseif (!$this->policy()->canCreateCourseware($this->userData())) {
            throw new ForbiddenException();
        }
    }

    /**
     * The language to write in (English name): the form's reference language, or the reader's.
     *
     * @return string
     */
    private function language(): string
    {
        $locale = (string)($this->request->getData('reference_locale') ?: I18n::getLocale());

        return Locale::getDisplayName(Locales::isActive($locale) ? $locale : Locales::default(), 'en');
    }
}
