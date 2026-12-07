<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Ai\Provider\FixtureProvider;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\IntegrationCase;

/**
 * The AI drafts: a competency table's rows, a curriculum's qualification process and a branch of
 * the hierarchy. Answers come from the fixture provider.
 */
class AiDraftingPagesTest extends IntegrationCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        FixtureProvider::reset();
    }

    protected function tearDown(): void
    {
        foreach (['AI_CONNECTION_1_TYPE', 'AI_CONNECTION_1_MODEL', 'AI_CATEGORY_DRAFTING', 'AI_CATEGORY_ANALYSIS'] as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    private function enableAi(): void
    {
        putenv('AI_CONNECTION_1_TYPE=fixture');
        putenv('AI_CONNECTION_1_MODEL=recorded');
        putenv('AI_CATEGORY_DRAFTING=1');
        putenv('AI_CATEGORY_ANALYSIS=1');
    }

    private function competency(string $key): int
    {
        return (int)$this->fetchTable('Competencies')->find()->where(['key' => $key])->firstOrFail()->get('id');
    }

    private function environment(string $code): int
    {
        return (int)$this->fetchTable('PerformanceEnvironments')->find()->where(['code' => $code])->firstOrFail()->get('id');
    }

    private function json(): array
    {
        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    public function testTheButtonsAppearOnlyWithAi(): void
    {
        $this->signIn('competency_manager');
        $this->get('/competency-tables/add');
        $this->assertResponseNotContains('data-table-draft');
        $this->get('/competencies');
        $this->assertResponseNotContains('Draft a branch with AI');
        $this->get('/competencies/draft-branch');
        $this->assertResponseCode(404);

        $this->enableAi();
        $this->get('/competency-tables/add');
        $this->assertResponseContains('data-table-draft');
        $this->get('/competencies');
        $this->assertResponseContains('Draft a branch with AI');
    }

    public function testATableIsDraftedFromTheDescription(): void
    {
        $this->signIn('competency_manager');
        $this->enableAi();
        $operate = $this->competency('operate-extinguisher');
        $classes = $this->competency('fire-classes');
        FixtureProvider::queue('competency_table.draft', json_encode([
            'rows' => [
                ['competency' => 'C' . $classes, 'environment' => 'A', 'reason' => 'Knows which extinguisher to use.'],
                ['competency' => 'C' . $operate, 'environment' => 'S', 'reason' => 'Practises on a training fire.'],
                ['competency' => 'C' . $classes, 'environment' => 'X', 'reason' => 'A repeat is dropped.'],
            ],
            'missing' => [['statement' => 'Inspect an extinguisher monthly', 'environment' => 'O', 'reason' => 'Part of the job.']],
            'notes' => 'Two rows.',
        ]));
        $this->post('/competency-tables/draft-rows', ['title' => 'Kitchen staff', 'job' => 'Cook', 'description' => 'Works by the deep fryers.', 'reference_locale' => 'en_CA']);
        $this->assertResponseOk();
        $answer = $this->json();
        $this->assertSame([$classes, $operate], array_column($answer['rows'], 'competency_id'));
        $this->assertSame([$this->environment('A'), $this->environment('S')], array_column($answer['rows'], 'performance_environment_id'));
        $this->assertSame('Operate a portable fire extinguisher', $answer['rows'][1]['text']);
        $this->assertSame('psychomotor', $answer['rows'][1]['domain']);
        $this->assertStringContainsString('Respond to fire emergencies', $answer['rows'][1]['path']);
        $this->assertSame('Inspect an extinguisher monthly', $answer['missing'][0]['statement']);
        $this->assertNotNull($answer['run_id']);
        $prompt = FixtureProvider::$received[0]->prompt;
        $this->assertStringContainsString('Works by the deep fryers.', $prompt);
        $this->assertStringContainsString('C' . $operate . ' | sub | psychomotor |', $prompt);
        $this->assertStringNotContainsString('| area |', $prompt);

        // Saving the drafted rows marks the revision AI-assisted.
        $this->post('/competency-tables/add', [
            'title' => 'Kitchen staff',
            'reference_locale' => 'en_CA',
            'ai_run_id' => $answer['run_id'],
            'competency_table_items' => [['competency_id' => $classes, 'performance_environment_id' => $this->environment('A')]],
        ]);
        $this->assertResponseCode(302);
        $table = $this->fetchTable('CompetencyTables')->find()->where(['key' => 'kitchen-staff'])->firstOrFail();
        $revision = $this->fetchTable('Revisions')->find()->where(['source' => 'CompetencyTables', 'foreign_key' => (string)$table->get('id')])->firstOrFail();
        $this->assertSame($answer['run_id'], $revision->get('ai_run_id'));

        // A competency it was not given is refused; no description, no draft.
        FixtureProvider::queue('competency_table.draft', json_encode(['rows' => [['competency' => 'C99999', 'environment' => 'A', 'reason' => '']], 'missing' => []]));
        $this->post('/competency-tables/draft-rows', ['description' => 'Cook.']);
        $this->assertResponseCode(503);
        $this->post('/competency-tables/draft-rows', ['description' => ' ']);
        $this->assertResponseCode(422);
    }

    public function testAQualificationProcessIsDraftedFromTheTable(): void
    {
        $user = $this->signIn('instructor');
        $memberships = $this->fetchTable('UnitMemberships');
        $unit = (int)$this->fetchTable('Units')->find()->where(['key' => 'training'])->firstOrFail()->get('id');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $unit, 'role' => 'instructor']));
        $this->enableAi();
        $table = (int)$this->fetchTable('CompetencyTables')->find()->where(['key' => 'floor-fire-warden'])->firstOrFail()->get('id');
        $staffing = (int)$this->fetchTable('StaffingProcesses')->find()->firstOrFail()->get('id');
        $course = (int)$this->fetchTable('Courses')->find()->where(['code' => 'FFW-101'])->firstOrFail()->get('id');
        FixtureProvider::queue('curriculum.qualification', json_encode([
            'rows' => [
                ['row' => 2, 'provider' => 'course', 'record' => 'CO' . $course, 'reason' => 'The course teaches it.'],
                ['row' => 9, 'provider' => 'external', 'record' => null, 'reason' => 'Nothing gives the sweep yet.'],
            ],
            'groups' => [['title' => 'Appointment', 'items' => ['SP' . $staffing]], ['title' => 'Training', 'items' => ['CO' . $course, 'CO' . $course]]],
            'notes' => 'One gap.',
        ]));
        $this->post('/curricula/draft-qualification', ['competency_table_id' => $table, 'reference_locale' => 'en_CA']);
        $this->assertResponseOk();
        $answer = $this->json();
        $this->assertSame(['group', 'staffing_process', 'group', 'course'], array_column($answer['rows'], 'type'));
        $this->assertSame('FFW-101 – Floor Fire Warden', $answer['rows'][3]['label']);
        $this->assertSame([2, 9], array_column($answer['recommendations'], 'row'));
        $this->assertSame('Course', $answer['recommendations'][0]['provider']);
        $this->assertSame(['A'], $answer['recommendations'][0]['reaches']);
        $this->assertNull($answer['recommendations'][1]['record']);
        // What each record gives is worked out in code and sent.
        $prompt = FixtureProvider::$received[0]->prompt;
        $this->assertMatchesRegularExpression('/CO' . $course . ' \| course \| FFW-101 Floor Fire Warden \| gives: R1 at A/', $prompt);
        $this->assertStringContainsString('R7 | Value the role of the floor fire warden | affective | requires A', $prompt);

        // A record of another type than the provider is refused.
        FixtureProvider::queue('curriculum.qualification', json_encode(['rows' => [['row' => 1, 'provider' => 'external', 'record' => 'CO' . $course, 'reason' => '']], 'groups' => []]));
        $this->post('/curricula/draft-qualification', ['competency_table_id' => $table]);
        $this->assertResponseCode(503);
        $this->post('/curricula/draft-qualification', ['competency_table_id' => '']);
        $this->assertResponseCode(422);
    }

    public function testReadersCannotDraft(): void
    {
        $this->signIn('reader');
        $this->enableAi();
        $this->post('/curricula/draft-qualification', ['competency_table_id' => 1]);
        $this->assertResponseCode(403);
        // The hierarchy's pages are for competency managers: others are turned away.
        $this->post('/competency-tables/draft-rows', ['description' => 'x']);
        $this->assertResponseCode(302);
        $this->assertSame([], FixtureProvider::$received);
        $this->get('/competencies/draft-branch');
        $this->assertResponseCode(302);
    }

    public function testABranchIsDraftedReviewedAndCreated(): void
    {
        $this->signIn('competency_manager');
        $this->enableAi();
        $safety = $this->competency('workplace-safety');
        $fire = $this->competency('respond-to-fire');
        FixtureProvider::queue('competency.draft_branch', json_encode([
            'nodes' => [
                ['ref' => 'n1', 'parent' => null, 'level' => 'general', 'existing' => 'C' . $fire],
                ['ref' => 'n2', 'parent' => 'n1', 'level' => 'specific', 'existing' => null, 'label' => 'Use a fire blanket'],
                ['ref' => 'n3', 'parent' => 'n2', 'level' => 'sub', 'existing' => null, 'verb' => 'p-operate', 'body' => 'a fire blanket on a pan fire'],
                ['ref' => 'n4', 'parent' => null, 'level' => 'general', 'existing' => null, 'label' => 'Prevent fires'],
                ['ref' => 'n5', 'parent' => 'n4', 'level' => 'specific', 'existing' => null, 'label' => 'Keep exits clear'],
            ],
            'notes' => 'Kitchen fires only.',
        ]));
        $this->get('/competencies/draft-branch');
        $this->assertResponseOk();
        $this->post('/competencies/draft-branch', ['step' => 'draft', 'material' => 'Kitchen staff smother pan fires with a blanket.', 'parent_id' => $safety, 'locale' => 'en_CA']);
        $this->assertResponseOk();
        $this->assertResponseContains('Already in the hierarchy');
        $this->assertResponseContains('value="Use a fire blanket"');
        $this->assertResponseContains('Kitchen fires only.');
        $prompt = FixtureProvider::$received[0]->prompt;
        $this->assertStringContainsString('under the area "Workplace safety"', $prompt);
        $this->assertStringContainsString('C' . $fire . ' | general | parent (top of the branch) | Respond to fire emergencies', $prompt);
        $this->assertStringNotContainsString('Communications', $prompt);
        $runId = (int)$this->fetchTable('AiRuns')->find()->orderByDesc('id')->firstOrFail()->get('id');

        $operate = (int)$this->fetchTable('Verbs')->find()->where(['key' => 'p-operate'])->firstOrFail()->get('id');
        $this->post('/competencies/draft-branch', [
            'step' => 'create', 'parent_id' => $safety, 'locale' => 'en_CA', 'ai_run_id' => $runId,
            'nodes' => [
                ['ref' => 'n1', 'parent' => '', 'level' => 'general', 'existing' => $fire],
                ['ref' => 'n2', 'parent' => 'n1', 'level' => 'specific', 'existing' => '', 'keep' => '1', 'label' => 'Use a fire blanket'],
                ['ref' => 'n3', 'parent' => 'n2', 'level' => 'sub', 'existing' => '', 'keep' => '1', 'verb_id' => $operate, 'body' => 'a fire blanket on a pan fire'],
                ['ref' => 'n4', 'parent' => '', 'level' => 'general', 'existing' => '', 'label' => 'Prevent fires'],
                ['ref' => 'n5', 'parent' => 'n4', 'level' => 'specific', 'existing' => '', 'keep' => '1', 'label' => 'Keep exits clear'],
            ],
        ]);
        $this->assertRedirect(['controller' => 'Competencies', 'action' => 'view', $safety]);
        $this->assertFlashMessage('2 competencies added from the draft. 2 left out.');
        $competencies = $this->fetchTable('Competencies');
        $blanket = $competencies->find()->where(['key' => 'use-a-fire-blanket'])->firstOrFail();
        $this->assertSame($fire, $blanket->get('parent_id'));
        $this->assertSame('specific', $blanket->get('level'));
        $sub = $competencies->find()->where(['key' => 'a-fire-blanket-on-a-pan-fire'])->firstOrFail();
        $this->assertSame($blanket->get('id'), $sub->get('parent_id'));
        $this->assertSame($operate, $sub->get('verb_id'));
        $this->assertFalse($competencies->exists(['key' => 'keep-exits-clear']));
        $revision = $this->fetchTable('Revisions')->find()->where(['source' => 'Competencies', 'foreign_key' => (string)$sub->get('id')])->firstOrFail();
        $this->assertSame($runId, $revision->get('ai_run_id'));

        // A refused node: nothing is added, the review comes back with the error.
        $count = $competencies->find()->count();
        $this->post('/competencies/draft-branch', [
            'step' => 'create', 'parent_id' => $safety, 'locale' => 'en_CA',
            'nodes' => [
                ['ref' => 'n1', 'parent' => '', 'level' => 'general', 'existing' => '', 'keep' => '1', 'label' => 'Prevent fires'],
                ['ref' => 'n2', 'parent' => 'n1', 'level' => 'specific', 'existing' => '', 'keep' => '1', 'label' => ''],
            ],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Nothing was added');
        $this->assertSame($count, $competencies->find()->count());
    }

    public function testADraftWithALevelThatDoesNotFitIsRefused(): void
    {
        $this->signIn('competency_manager');
        $this->enableAi();
        FixtureProvider::queue('competency.draft_branch', json_encode(['nodes' => [
            ['ref' => 'n1', 'parent' => null, 'level' => 'sub', 'existing' => null, 'verb' => 'p-operate', 'body' => 'a hose'],
        ]]));
        $this->post('/competencies/draft-branch', ['step' => 'draft', 'material' => 'Hoses.', 'parent_id' => '', 'locale' => 'en_CA']);
        $this->assertResponseOk();
        $this->assertResponseNotContains('branch-review');
        $this->assertResponseContains('branch-material');
    }
}
