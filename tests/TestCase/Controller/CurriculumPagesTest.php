<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Curriculum;
use App\Service\Competencies\ReferenceDataset;
use App\Service\Curricula\Coverage;
use App\Test\TestCase\IntegrationCase;
use Cake\Core\Configure;

class CurriculumPagesTest extends IntegrationCase
{
    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        $this->unit = (int)$this->fetchTable('Units')->find()->where(['key' => 'training'])->firstOrFail()->get('id');
    }

    protected function tearDown(): void
    {
        Configure::write('LoCms.guestAccess', false);
        parent::tearDown();
    }

    private function instructor(): void
    {
        $user = $this->signIn('instructor', ['username' => 'instructor', 'email' => 'instructor@example.org']);
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $this->unit, 'role' => 'instructor']));
    }

    private function curriculum(): Curriculum
    {
        /** @var \App\Model\Entity\Curriculum */
        return $this->fetchTable('Curricula')->find()->contain(['CurriculumItems'])->firstOrFail();
    }

    private function id(string $table, string $field, string $value): int
    {
        return (int)$this->fetchTable($table)->find()->where([$table . '.' . $field => $value])->firstOrFail()->get('id');
    }

    /**
     * Coverage status by the key of each row's competency.
     *
     * @return array<string, string>
     */
    private function statuses(Curriculum $curriculum): array
    {
        $out = [];
        foreach ((new Coverage($curriculum))->rows() as $row) {
            $out[(string)$row['competency']->get('key')] = $row['status'];
        }

        return $out;
    }

    public function testTheReferenceCurriculumCoversTheWardenTableWithGaps(): void
    {
        $curriculum = $this->curriculum();
        $this->assertSame(
            ['group', 'staffing_process', 'group', 'course', 'external_training'],
            array_map(fn($i) => $i->type, $curriculum->curriculum_items),
        );
        $this->assertSame([
            'fire-classes' => Coverage::COVERED,
            'extinguisher-labels' => Coverage::COVERED,
            'pass-technique' => Coverage::COVERED,
            // Live-fire practice at S.
            'operate-extinguisher' => Coverage::COVERED,
            // The course's walk-through is at S, above the A required.
            'evacuation-routes' => Coverage::COVERED,
            'fire-alarm' => Coverage::COVERED,
            // The appointment gives it at X only.
            'warden-role' => Coverage::PARTIAL,
            'coordinate-evacuation' => Coverage::NONE,
            'floor-sweep' => Coverage::NONE,
            // The appointment asks for the whole specific competency, so both of its subs.
            'emergency-call' => Coverage::COVERED,
            'status-report' => Coverage::COVERED,
        ], $this->statuses($curriculum));
        $this->assertSame(
            [Coverage::COVERED => 8, Coverage::PARTIAL => 1, Coverage::NONE => 2, Coverage::NOT_APPLICABLE => 0],
            (new Coverage($curriculum))->summary(),
        );

        $again = (new ReferenceDataset())->loadCourseware();
        $this->assertSame(0, $again['curricula']);
        $this->assertSame(1, $this->fetchTable('Curricula')->find()->count());
    }

    public function testARowAboveSubCompetencyLevelAsksForEverySubUnderIt(): void
    {
        $tables = $this->fetchTable('CompetencyTables');
        $table = $tables->get($this->curriculum()->competency_table_id, contain: ['CompetencyTableItems']);
        $tables->patchEntity($table, ['competency_table_items' => [
            ['competency_id' => $this->id('Competencies', 'key', 'use-extinguisher'), 'performance_environment_id' => $this->id('PerformanceEnvironments', 'code', 'A')],
            ['competency_id' => $this->id('Competencies', 'key', 'evacuate-building'), 'performance_environment_id' => $this->id('PerformanceEnvironments', 'code', 'S')],
            ['competency_id' => $this->id('Competencies', 'key', 'fire-alarm'), 'performance_environment_id' => $this->id('PerformanceEnvironments', 'code', 'N')],
        ]], ['associated' => ['CompetencyTableItems']]);
        $tables->saveOrFail($table, ['associated' => ['CompetencyTableItems']]);

        $rows = (new Coverage($this->curriculum()))->rows();
        // The course teaches three of the four subs at A; live-fire practice gives the fourth at S.
        $this->assertSame(Coverage::COVERED, $rows[0]['status']);
        $this->assertSame([4, 4, 4], [$rows[0]['asked'], $rows[0]['given'], $rows[0]['met']]);
        $this->assertSame(['course', 'external_training'], array_map(fn($s) => $s['item']->type, $rows[0]['sources']));
        $this->assertSame(['A'], $rows[0]['sources'][0]['codes']);
        // Evacuating at S: the walk-through gives two subs at S, the appointment one at X, the rest nothing.
        $this->assertSame(Coverage::PARTIAL, $rows[1]['status']);
        $this->assertSame(5, $rows[1]['asked']);
        $this->assertSame(2, $rows[1]['met']);
        $this->assertSame(
            ['warden-role', 'coordinate-evacuation', 'floor-sweep'],
            array_map(fn($c) => $c->get('key'), $rows[1]['short']),
        );
        $this->assertSame(Coverage::NOT_APPLICABLE, $rows[2]['status']);
    }

    public function testReadersSeeTheOutlineAndTheCoverage(): void
    {
        $this->signIn('reader');
        $id = $this->curriculum()->id;
        $this->get('/curricula');
        $this->assertResponseOk();
        $this->assertResponseContains('Floor fire warden qualification');
        $this->assertResponseContains('Leads to: Floor fire warden');

        $this->get('/curricula/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('Group 1: <span');
        $this->assertResponseContains('Appointing floor fire wardens');
        $this->assertResponseContains('FFW-101 – Floor Fire Warden');
        $this->assertResponseContains('City fire department');
        $this->assertResponseContains('Covered: 8');
        $this->assertResponseContains('Partly covered: 1');
        $this->assertResponseContains('Not covered: 2');
        $this->assertResponseContains('Below the required environment');
        $this->assertResponseContains('Maintaining the competencies');
        $this->assertResponseContains('2 h');
        $this->assertResponseNotContains('>Edit<');

        $this->get('/staffing-processes/view/' . $this->id('StaffingProcesses', 'title', 'Appointing floor fire wardens'));
        $this->assertResponseOk();
        $this->assertResponseContains('Competencies a new hire brings');
        $this->assertResponseContains('Used in curricula');

        $this->get('/external-trainings');
        $this->assertResponseOk();
        $this->assertResponseContains('Live-fire extinguisher practice');

        $this->get('/competency-tables/view/' . $this->curriculum()->competency_table_id);
        $this->assertResponseContains('Curricula leading to this table');

        $this->get('/courses/view/' . $this->id('Courses', 'code', 'FFW-101'));
        $this->assertResponseContains('Used in curricula');
    }

    public function testFrenchReadersSeeTheTranslatedOutline(): void
    {
        $this->signIn('reader', ['locale' => 'fr_CA']);
        $this->get('/curricula/view/' . $this->curriculum()->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Qualification de responsable d&#039;étage');
        $this->assertResponseContains('Désignation');
        $this->assertResponseContains('Pratique d&#039;extinction sur feu réel');
    }

    public function testGuestsReadCurriculaOnlyWhenGuestAccessIsOn(): void
    {
        $id = $this->curriculum()->id;
        $this->get('/curricula/view/' . $id);
        $this->assertRedirectContains('/login');
        Configure::write('LoCms.guestAccess', true);
        $this->get('/curricula/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('Coverage of the competency table');
    }

    public function testInstructorsWriteExternalTrainingWithItsCompetencies(): void
    {
        $this->instructor();
        $this->get('/external-trainings/add');
        $this->assertResponseOk();
        $this->assertResponseContains('id="rows"');
        $this->assertResponseContains('name="provider"');

        $operate = $this->id('Competencies', 'key', 'operate-extinguisher');
        $sweep = $this->id('Competencies', 'key', 'floor-sweep');
        $s = $this->id('PerformanceEnvironments', 'code', 'S');
        $this->post('/external-trainings/add', [
            'title' => 'Fire warden certificate',
            'provider' => ' Safety college ',
            'reference_locale' => 'en_CA',
            'units' => ['_ids' => [$this->unit]],
            'covered_competencies' => [
                ['competency_id' => $sweep, 'performance_environment_id' => ''],
            ],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Every row needs an environment.');

        $this->post('/external-trainings/add', [
            'title' => 'Fire warden certificate',
            'provider' => ' Safety college ',
            'reference_locale' => 'en_CA',
            'units' => ['_ids' => [$this->unit]],
            'covered_competencies' => [
                ['competency_id' => $sweep, 'performance_environment_id' => $s],
                ['competency_id' => $operate, 'performance_environment_id' => $s],
            ],
        ]);
        $training = $this->fetchTable('ExternalTrainings')->find()->contain(['CoveredCompetencies'])->where(['ExternalTrainings.title' => 'Fire warden certificate'])->firstOrFail();
        $this->assertRedirect(['controller' => 'ExternalTrainings', 'action' => 'view', $training->id]);
        $this->assertSame('Safety college', $training->get('provider'));
        $this->assertSame([[$sweep, 1], [$operate, 2]], array_map(fn($c) => [$c->competency_id, $c->sort_order], $training->get('covered_competencies')));

        // Removing every row saves an empty list, in one revision more.
        $this->post('/external-trainings/edit/' . $training->id, [
            'title' => 'Fire warden certificate',
            'reference_locale' => 'en_CA',
            'units' => ['_ids' => [$this->unit]],
            'covered_competencies' => '',
        ]);
        $this->assertRedirect();
        $this->assertSame(0, $this->fetchTable('ExternalTrainingCompetencies')->find()->where(['external_training_id' => $training->id])->count());
        $this->assertSame(2, $this->fetchTable('ExternalTrainings')->revisions()->findRevisions($training->id)->count());

        // Revision 1 brings the rows back.
        $this->post('/external-trainings/restore/' . $training->id . '/1');
        $this->assertSame(2, $this->fetchTable('ExternalTrainingCompetencies')->find()->where(['external_training_id' => $training->id])->count());
    }

    public function testInstructorsBuildACurriculumOutline(): void
    {
        $this->instructor();
        $this->get('/curricula/add');
        $this->assertResponseOk();
        $this->assertResponseContains('id="curriculum-outline-editor"');
        $this->assertResponseContains('Appointing floor fire wardens');

        $table = $this->id('CompetencyTables', 'key', 'employee');
        $course = $this->id('Courses', 'code', 'FFW-101');
        $training = $this->id('ExternalTrainings', 'title', 'Live-fire extinguisher practice');
        $data = [
            'title' => 'Employee fire safety',
            'reference_locale' => 'en_CA',
            'competency_table_id' => $table,
            'units' => ['_ids' => [$this->unit]],
            'curriculum_items' => [
                ['type' => 'group', 'title' => ''],
                ['type' => 'course', 'course_id' => $course],
            ],
        ];
        $this->post('/curricula/add', $data);
        $this->assertResponseOk();
        $this->assertResponseContains('Every group of the outline needs a title.');

        $data['curriculum_items'] = [
            ['type' => 'course', 'course_id' => $course],
            ['type' => 'group', 'title' => ' On the job ', 'title_translations' => ['fr_CA' => ' Au travail ']],
            ['type' => 'external_training', 'external_training_id' => $training, 'depth' => 0],
            ['type' => 'staffing_process', 'staffing_process_id' => 0],
            ['type' => 'nonsense', 'course_id' => $course],
        ];
        $this->post('/curricula/add', $data);
        $curriculum = $this->fetchTable('Curricula')->find()->contain(['CurriculumItems'])->where(['Curricula.title' => 'Employee fire safety'])->firstOrFail();
        $this->assertRedirect(['controller' => 'Curricula', 'action' => 'view', $curriculum->id]);
        $this->assertSame(
            [['course', 1, null], ['group', 0, 'On the job'], ['external_training', 1, null]],
            array_map(fn($i) => [$i->type, $i->depth, $i->title], $curriculum->get('curriculum_items')),
        );
        $this->assertSame(['fr_CA' => 'Au travail'], $curriculum->get('curriculum_items')[1]->title_translations);

        $this->get('/curricula/view/' . $curriculum->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Edit');
        // The employee table: the course and live-fire practice cover all but the emergency call.
        $this->assertResponseContains('Covered: 5');
        $this->assertResponseContains('Not covered: 1');

        $this->get('/curricula/edit/' . $curriculum->id);
        $this->assertResponseOk();
        $this->assertResponseContains('value="On the job"');
        $this->assertResponseContains('value="Au travail"');
    }

    public function testWhatACurriculumUsesIsRetiredRatherThanDeleted(): void
    {
        $this->instructor();
        $training = $this->id('ExternalTrainings', 'title', 'Live-fire extinguisher practice');
        $this->get('/external-trainings/view/' . $training);
        $this->assertResponseNotContains('>Delete<');
        $this->post('/external-trainings/delete/' . $training);
        $this->assertRedirect();
        $this->assertTrue($this->fetchTable('ExternalTrainings')->exists(['id' => $training]));

        $courses = $this->fetchTable('Courses');
        $this->assertTrue($courses->inUse($courses->get($this->id('Courses', 'code', 'FFW-101'))));
        $competencies = $this->fetchTable('Competencies');
        $this->assertTrue($competencies->inUse($competencies->get($this->id('Competencies', 'key', 'warden-role'))));

        $curriculum = $this->curriculum();
        $this->post('/curricula/delete/' . $curriculum->id);
        $this->assertRedirect(['controller' => 'Curricula', 'action' => 'index']);
        $this->assertFalse($this->fetchTable('Curricula')->exists(['id' => $curriculum->id]));
        $this->assertFalse($this->fetchTable('CurriculumItems')->exists(['curriculum_id' => $curriculum->id]));
        $this->post('/external-trainings/delete/' . $training);
        $this->assertFalse($this->fetchTable('ExternalTrainings')->exists(['id' => $training]));
    }

    public function testReadersCannotWrite(): void
    {
        $this->signIn('reader');
        $this->get('/curricula/add');
        $this->assertResponseCode(403);
        $this->post('/staffing-processes/edit/' . $this->id('StaffingProcesses', 'title', 'Appointing floor fire wardens'), ['title' => 'x']);
        $this->assertResponseCode(403);
    }

    public function testSearchAndUnitPagesListTheNewTypes(): void
    {
        $this->signIn('reader');
        $this->get('/search?q=warden');
        $this->assertResponseOk();
        $this->assertResponseContains('Floor fire warden qualification');
        $this->assertResponseContains('Appointing floor fire wardens');
        $this->get('/search?q=live-fire&type[]=ExternalTrainings');
        $this->assertResponseContains('Live-fire extinguisher practice');
        $this->get('/units/training');
        $this->assertResponseOk();
        $this->assertResponseContains('Curricula');
        $this->assertResponseContains('Staffing processes');
    }
}
