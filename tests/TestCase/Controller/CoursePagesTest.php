<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Ai\Provider\FixtureProvider;
use App\Model\Entity\Course;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\IntegrationCase;

class CoursePagesTest extends IntegrationCase
{
    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        $this->unit = (int)$this->fetchTable('Units')->find()->where(['key' => 'training'])->firstOrFail()->get('id');
        FixtureProvider::reset();
    }

    protected function tearDown(): void
    {
        foreach (['AI_CONNECTION_1_TYPE', 'AI_CONNECTION_1_MODEL', 'AI_CATEGORY_DRAFTING', 'AI_CATEGORY_ANALYSIS'] as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    private function instructor(): void
    {
        $user = $this->signIn('instructor', ['username' => 'instructor', 'email' => 'instructor@example.org']);
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $this->unit, 'role' => 'instructor']));
    }

    private function enableAi(): void
    {
        putenv('AI_CONNECTION_1_TYPE=fixture');
        putenv('AI_CONNECTION_1_MODEL=recorded');
        putenv('AI_CATEGORY_DRAFTING=1');
        putenv('AI_CATEGORY_ANALYSIS=1');
    }

    private function id(string $table, string $title): int
    {
        return (int)$this->fetchTable($table)->find()->where([$table . '.title' => $title])->firstOrFail()->get('id');
    }

    private function course(): Course
    {
        /** @var \App\Model\Entity\Course */
        return $this->fetchTable('Courses')->find()->where(['code' => 'FFW-101'])->contain(['CourseOutlineItems', 'CourseExams'])->firstOrFail();
    }

    public function testTheReferenceCourseIsLoadedOnce(): void
    {
        $course = $this->course();
        $this->assertSame('Floor Fire Warden', $course->title);
        $this->assertSame(
            ['group', 'learning_activity', 'learning_object', 'learning_object', 'learning_object', 'group', 'learning_activity', 'learning_object', 'learning_object'],
            array_map(fn($i) => $i->type, $course->course_outline_items),
        );
        $this->assertSame([0, 1, 2, 2, 2, 0, 1, 2, 2], array_map(fn($i) => $i->depth, $course->course_outline_items));
        $this->assertSame(['fr_CA' => 'Extincteurs portatifs'], $course->course_outline_items[0]->title_translations);
        $this->assertCount(1, (array)$course->get('course_exams'));

        $again = (new ReferenceDataset())->loadCourseware();
        $this->assertSame(0, $again['courses']);
        $this->assertSame(1, $this->fetchTable('Courses')->find()->count());
    }

    public function testTheCourseIsAddedToCoursewareLoadedBefore(): void
    {
        // The reference curriculum uses the course: it goes first.
        $curricula = $this->fetchTable('Curricula');
        $curricula->deleteOrFail($curricula->find()->firstOrFail());
        $courses = $this->fetchTable('Courses');
        $courses->deleteOrFail($this->course());
        $counts = (new ReferenceDataset())->loadCourseware();
        $this->assertSame(1, $counts['courses']);
        $this->assertSame(0, $counts['references'] + $counts['learning_objects'] + $counts['learning_activities'] + $counts['exams']);
        $this->assertCount(9, $this->course()->course_outline_items);
    }

    public function testInstructorReadsTheCourseWithItsOutlineAndTotals(): void
    {
        $this->instructor();
        $id = $this->course()->id;
        $this->get('/courses/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('FFW-101');
        $this->assertResponseContains('Group 1: <span');
        $this->assertResponseContains('Portable fire extinguishers');
        $this->assertResponseContains('/learning-activities/view/' . $this->id('LearningActivities', 'Extinguisher briefing'));
        $this->assertResponseContains('/learning-objects/view/' . $this->id('LearningObjects', 'The PASS technique'));
        // 45 + 60 minutes against 2 hours planned.
        $this->assertResponseContains('1 h 45 min');
        $this->assertResponseContains('Fits the planned duration');
        $this->assertResponseContains('Competencies taught');
        $this->assertResponseContains('Extinguishers: written test');
        $this->assertResponseContains('Course training standards');
        $this->assertResponseContains('Break (5 min)');

        $this->get('/learning-activities/view/' . $this->id('LearningActivities', 'Extinguisher briefing'));
        $this->assertResponseContains('Used in courses');
        $this->assertResponseContains('FFW-101 – Floor Fire Warden');
    }

    public function testReadersSeeTheOutlineButNotWhatIsForInstructors(): void
    {
        $this->signIn('reader');
        $id = $this->course()->id;
        $this->get('/courses');
        $this->assertResponseOk();
        $this->assertResponseContains('FFW-101');
        $this->get('/courses/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('Extinguisher briefing');
        $this->assertResponseNotContains('/learning-activities/view/');
        $this->assertResponseContains('/learning-objects/view/');
        $this->assertResponseNotContains('Extinguishers: written test');
        $this->assertResponseNotContains('Break (5 min)');
        $this->assertResponseNotContains('>Edit<');
    }

    public function testFrenchReaderSeesTranslatedGroupTitles(): void
    {
        $this->signIn('reader', ['locale' => 'fr_CA']);
        $this->get('/courses/view/' . $this->course()->id);
        $this->assertResponseContains('Extincteurs portatifs');
        $this->assertResponseContains('Responsable d&#039;étage en cas d&#039;incendie');
    }

    public function testInstructorWritesACourseWithAnOutline(): void
    {
        $this->instructor();
        $this->get('/courses/add');
        $this->assertResponseOk();
        $this->assertResponseContains('id="outline-editor"');
        $briefing = $this->id('LearningActivities', 'Extinguisher briefing');
        $pass = $this->id('LearningObjects', 'The PASS technique');
        $alarm = $this->id('LearningObjects', 'When the fire alarm sounds');
        $ffw = $this->course()->id;
        $this->post('/courses/add', [
            'code' => ' FFW-201 ',
            'title' => 'Floor Fire Warden, refresher',
            'reference_locale' => 'en_CA',
            'duration_minutes' => '30',
            'units' => ['_ids' => [$this->unit]],
            'prerequisites' => ['_ids' => [$ffw]],
            'course_exams' => [['exam_id' => $this->id('Exams', 'Extinguishers: written test')]],
            'course_outline_items' => [
                ['type' => 'learning_object', 'depth' => '2', 'learning_object_id' => $alarm],
                ['type' => 'group', 'title' => 'Refresher', 'title_translations' => ['fr_CA' => 'Rappel']],
                ['type' => 'learning_activity', 'learning_activity_id' => $briefing],
                ['type' => 'learning_object', 'depth' => '2', 'learning_object_id' => $pass],
                ['type' => 'learning_object', 'depth' => '2', 'learning_object_id' => ''],
            ],
        ]);
        $course = $this->fetchTable('Courses')->find()->where(['code' => 'FFW-201'])->contain(['CourseOutlineItems', 'Prerequisites'])->firstOrFail();
        $this->assertRedirect('/courses/view/' . $course->id);
        // Above every group, a learning object is in no group; blank rows are dropped.
        $this->assertSame([[1, 'learning_object'], [0, 'group'], [1, 'learning_activity'], [2, 'learning_object']], array_map(
            fn($i) => [$i->depth, $i->type],
            $course->course_outline_items,
        ));
        $this->assertSame([$ffw], array_map(fn($c) => $c->id, $course->prerequisites));

        $this->get('/courses/view/' . $course->id);
        $this->assertResponseContains('15 minutes over the planned duration');
        $this->assertResponseContains('FFW-101 – Floor Fire Warden');
        $this->get('/courses/view/' . $ffw);
        $this->assertResponseContains('Required by');

        $this->get('/courses/edit/' . $course->id);
        $this->assertResponseOk();
        $this->assertResponseContains('value="Rappel"');
        $this->assertResponseContains('data-type="learning_activity" data-depth="1" data-id="' . $briefing . '"');

        // Used: the prerequisite, the activity, the exam and the learning objects cannot be deleted.
        foreach (['/courses/delete/' . $ffw, '/learning-activities/delete/' . $briefing, '/learning-objects/delete/' . $alarm] as $url) {
            $this->post($url);
        }
        $this->assertTrue($this->fetchTable('Courses')->exists(['id' => $ffw]));
        $this->assertTrue($this->fetchTable('LearningActivities')->exists(['id' => $briefing]));
        $this->assertTrue($this->fetchTable('LearningObjects')->exists(['id' => $alarm]));
    }

    public function testCodesAreUniqueGroupsNeedTitlesAndPrerequisitesHaveNoCycle(): void
    {
        $this->instructor();
        $ffw = $this->course();
        $this->post('/courses/add', [
            'code' => 'FFW-101',
            'title' => 'Twice',
            'units' => ['_ids' => [$this->unit]],
            'course_outline_items' => [['type' => 'group', 'title' => ' ']],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Another course has this code.');
        $this->assertResponseContains('Every group of the outline needs a title.');

        $courses = $this->fetchTable('Courses');
        $second = $courses->saveOrFail($courses->newEntity([
            'code' => 'FFW-201', 'title' => 'Next', 'units' => ['_ids' => [$this->unit]], 'prerequisites' => ['_ids' => [$ffw->id]],
        ], ['associated' => ['Units', 'Prerequisites']]));
        $this->post('/courses/edit/' . $ffw->id, [
            'code' => 'FFW-101',
            'title' => 'Floor Fire Warden',
            'units' => ['_ids' => [$this->unit]],
            'prerequisites' => ['_ids' => [$second->id]],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('A course cannot require itself, directly or through its prerequisites.');
    }

    public function testRestoringARevisionRestoresTheOutline(): void
    {
        $this->instructor();
        $course = $this->course();
        $this->post('/courses/edit/' . $course->id, [
            'code' => 'FFW-101',
            'title' => 'Floor Fire Warden',
            'units' => ['_ids' => [$this->unit]],
            'course_outline_items' => [['type' => 'group', 'title' => 'Only a group']],
        ]);
        $this->assertCount(1, $this->course()->course_outline_items);
        $this->post('/courses/restore/' . $course->id . '/1');
        $items = $this->course()->course_outline_items;
        $this->assertCount(9, $items);
        $this->assertSame('Portable fire extinguishers', $items[0]->title);
        $this->assertSame(['fr_CA' => 'Extincteurs portatifs'], $items[0]->title_translations);
    }

    public function testAiProposesAnOutlineFromTheGivenRecordsOnly(): void
    {
        $this->instructor();
        $this->enableAi();
        $briefing = $this->id('LearningActivities', 'Extinguisher briefing');
        $classes = $this->id('LearningObjects', 'The classes of fire');
        $routes = $this->id('LearningObjects', 'The evacuation routes of your floor');
        FixtureProvider::queue('course.outline', json_encode(['groups' => [
            ['title' => 'Fire', 'items' => [['activity' => 'LA' . $briefing, 'objects' => ['LO' . $classes]], ['object' => 'LO' . $routes]]],
        ], 'schedule' => '| Time | Part |', 'notes' => 'No activity teaches the routes.']));
        $this->post('/courses/propose-outline', ['learning_objects' => [$classes, $routes], 'reference_locale' => 'en_CA']);
        $this->assertResponseOk();
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame(['group', 'learning_activity', 'learning_object', 'learning_object'], array_column($answer['rows'], 'type'));
        $this->assertSame([0, 1, 2, 1], array_column($answer['rows'], 'depth'));
        $this->assertSame('Extinguisher briefing', $answer['rows'][1]['label']);
        $this->assertSame('No activity teaches the routes.', $answer['notes']);

        // An id it was not given is refused.
        FixtureProvider::queue('course.outline', json_encode(['groups' => [['title' => 'Fire', 'items' => [['object' => 'LO99999']]]]]));
        $this->post('/courses/propose-outline', ['learning_objects' => [$classes]]);
        $this->assertResponseCode(503);

        $this->post('/courses/propose-outline', ['learning_objects' => []]);
        $this->assertResponseCode(422);
    }

    public function testAiDraftsTheCourseTexts(): void
    {
        $this->instructor();
        $this->enableAi();
        FixtureProvider::queue('course.texts', json_encode(['introduction' => 'Intro.', 'summary' => 'Summary.', 'course_standards' => 'Standards.']));
        $this->post('/courses/draft-texts', [
            'title' => 'Wardens',
            'course_outline_items' => [
                ['type' => 'learning_activity', 'learning_activity_id' => $this->id('LearningActivities', 'Extinguisher briefing')],
                ['type' => 'learning_object', 'depth' => '2', 'learning_object_id' => $this->id('LearningObjects', 'The PASS technique')],
            ],
        ]);
        $this->assertResponseOk();
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame(['introduction' => 'Intro.', 'summary' => 'Summary.', 'course_standards' => 'Standards.'], $answer['fields']);

        $this->post('/courses/draft-texts', ['title' => 'Empty']);
        $this->assertResponseCode(422);
    }

    public function testTimeframeCheckWorksOutTheNumbersAndAsksOnlyWhenOver(): void
    {
        $this->instructor();
        $this->enableAi();
        $course = $this->course();
        $this->post('/courses/check-timeframe/' . $course->id);
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('fits', $answer['status']);
        $this->assertSame(105, $answer['delivered']);
        $this->assertNull($answer['run_id'], 'No model is asked when the course fits');

        $courses = $this->fetchTable('Courses');
        $courses->saveOrFail($courses->patchEntity($courses->get($course->id), ['duration_minutes' => 90]));
        FixtureProvider::queue('course.timeframe', json_encode(['options' => [
            ['kind' => 'move', 'competencies' => ['fire-classes'], 'minutes' => 10, 'effect' => 'Hire people who know them.'],
            ['kind' => 'lengthen', 'competencies' => [], 'minutes' => 15, 'effect' => 'Fifteen more minutes.'],
        ]]));
        $this->post('/courses/check-timeframe/' . $course->id);
        $this->assertResponseOk();
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('over', $answer['status']);
        $this->assertSame(15, $answer['excess']);
        $this->assertSame('15 minutes', $answer['excess_text']);
        $this->assertSame(['List the classes of fire'], $answer['options'][0]['competencies']);

        FixtureProvider::queue('course.timeframe', json_encode(['options' => [['kind' => 'shorten', 'minutes' => 5, 'effect' => 'x']]]));
        $this->post('/courses/check-timeframe/' . $course->id);
        $this->assertResponseCode(503);
    }

    public function testAlignmentCheckAndWhoMayRunIt(): void
    {
        $this->enableAi();
        $course = $this->course();
        $this->signIn('reader');
        $this->post('/courses/check-alignment/' . $course->id);
        $this->assertResponseCode(403);

        $this->instructor();
        $this->get('/courses/view/' . $course->id);
        $this->assertResponseContains('Check the alignment');
        FixtureProvider::queue('course.alignment', json_encode(['findings' => [
            ['competency' => 'pass-technique', 'severity' => 'warning', 'finding' => 'Only demonstrated.', 'suggestion' => 'Let learners practise.'],
        ]]));
        $this->post('/courses/check-alignment/' . $course->id);
        $this->assertResponseOk();
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('warning', $answer['findings'][0]['severity']);
        $this->assertSame('Describe the PASS technique', $answer['findings'][0]['competency']);
    }
}
