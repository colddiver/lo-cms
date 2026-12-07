<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Ai\Provider\FixtureProvider;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\IntegrationCase;
use Cake\Core\Configure;
use Laminas\Diactoros\UploadedFile;

class CompetencyPagesTest extends IntegrationCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new ReferenceDataset())->load();
    }

    protected function tearDown(): void
    {
        foreach (['AI_CONNECTION_1_TYPE', 'AI_CONNECTION_1_MODEL', 'AI_CATEGORY_ANALYSIS'] as $name) {
            putenv($name);
        }
        FixtureProvider::reset();
        parent::tearDown();
    }

    private function id(string $table, string $key): int
    {
        return (int)$this->fetchTable($table)->find()->where(['key' => $key])->firstOrFail()->get('id');
    }

    private function verb(string $key): int
    {
        return $this->id('Verbs', $key);
    }

    public function testReadersBrowseSearchAndReadButCannotEdit(): void
    {
        $this->signIn('reader');
        $this->get('/competencies');
        $this->assertResponseOk();
        $this->assertResponseContains('Workplace safety');
        $this->assertResponseContains('List the classes of fire');
        $this->assertResponseNotContains('Add a competency area');

        $this->get('/competencies?q=extinguisher+label');
        $this->assertResponseContains('1 competency matches');
        $this->assertResponseContains('Identify the type of an extinguisher from its label');

        $this->get('/competencies/view/' . $this->id('Competencies', 'operate-extinguisher'));
        $this->assertResponseOk();
        $this->assertResponseContains('Floor fire warden');
        $this->assertResponseContains('Use a portable fire extinguisher');

        $this->get('/competencies/add');
        $this->assertRedirect();
    }

    public function testFrenchReader(): void
    {
        $this->signIn('reader', ['locale' => 'fr_CA']);
        $this->get('/competencies');
        $this->assertResponseContains('Sécurité au travail');
        $this->assertResponseContains('Faire fonctionner un extincteur portatif');
    }

    public function testManagerBuildsABranch(): void
    {
        $this->signIn('competency_manager');
        $this->post('/competencies/add', ['label' => 'First aid', '_translations' => ['fr_CA' => ['label' => 'Premiers soins']]]);
        $area = $this->fetchTable('Competencies')->find()->where(['key' => 'first-aid'])->firstOrFail();
        $this->assertRedirect('/competencies/view/' . $area->id);
        $this->assertSame('area', $area->get('level'));

        $this->post('/competencies/add?parent=' . $area->id, ['label' => 'Give first aid']);
        $general = $this->fetchTable('Competencies')->find()->where(['key' => 'give-first-aid'])->firstOrFail();
        $this->assertSame('general', $general->get('level'));
        $this->assertSame($area->id, $general->get('parent_id'));

        $this->get('/competencies/add?parent=' . $this->id('Competencies', 'fire-classes'));
        $this->assertResponseCode(400);
    }

    public function testReuseBeforeCreating(): void
    {
        $this->signIn('competency_manager');
        $parent = $this->id('Competencies', 'use-extinguisher');
        $data = ['verb_id' => $this->verb('c-name'), 'body' => 'the classes of fires'];
        $this->post('/competencies/add?parent=' . $parent, $data);
        $this->assertResponseOk();
        $this->assertResponseContains('Similar sub-competencies already exist');
        $this->assertResponseContains('List the classes of fire');
        $this->assertResponseContains('Create it anyway');
        $this->assertFalse($this->fetchTable('Competencies')->exists(['key' => 'the-classes-of-fires']));

        $this->post('/competencies/add?parent=' . $parent, $data + ['reuse_reviewed' => 1]);
        $this->assertResponseCode(302);
        $this->assertTrue($this->fetchTable('Competencies')->exists(['key' => 'the-classes-of-fires']));

        $this->get('/competencies/similar?body=' . rawurlencode('classes of fire'));
        $this->assertContentType('application/json');
        $this->assertResponseContains('List the classes of fire');
    }

    public function testEditTakesALockAndKeepsHistory(): void
    {
        $this->signIn('competency_manager');
        $id = $this->id('Competencies', 'pass-technique');
        $this->get('/competencies/edit/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('data-lock-source="Competencies"');
        $this->assertResponseContains('name="_translations[fr_CA][body]"');
        $this->assertTrue($this->fetchTable('EditLocks')->exists(['source' => 'Competencies', 'foreign_key' => (string)$id]));

        $this->post('/competencies/edit/' . $id, ['verb_id' => $this->verb('c-explain'), 'body' => 'the PASS technique', 'revision_comment' => 'Explain, not describe']);
        $this->assertRedirect('/competencies/view/' . $id);
        $this->get('/competencies/revisions/' . $id);
        $this->assertResponseContains('Explain, not describe');
        $this->get('/competencies/compare/' . $id . '?from=1&to=2');
        $this->assertResponseContains('verb_id');

        $this->post('/competencies/restore/' . $id . '/1');
        $this->assertRedirect('/competencies/view/' . $id);
        $this->assertSame($this->verb('c-describe'), $this->fetchTable('Competencies')->get($id)->get('verb_id'));
    }

    public function testMoveRetireAndDelete(): void
    {
        $this->signIn('competency_manager');
        $first = $this->id('Competencies', 'fire-classes');
        $second = $this->id('Competencies', 'extinguisher-labels');
        $this->post('/competencies/move/' . $second . '/up');
        $order = $this->fetchTable('Competencies')->find()->where(['key IN' => ['fire-classes', 'extinguisher-labels']])->orderByAsc('lft')->all()->extract('key')->toList();
        $this->assertSame(['extinguisher-labels', 'fire-classes'], $order);

        $this->post('/competencies/retire/' . $first);
        $this->assertFalse($this->fetchTable('Competencies')->get($first)->get('active'));
        $this->get('/competencies');
        $this->assertResponseNotContains('List the classes of fire');

        $this->post('/competencies/delete/' . $first);
        $this->assertTrue($this->fetchTable('Competencies')->exists(['id' => $first]), 'A competency a table lists is not deleted');
    }

    public function testImportChecksThenImports(): void
    {
        $this->signIn('competency_manager');
        $csv = "key,parent,label_en,label_fr\nfirst-aid,,First aid,Premiers soins\n";
        $path = TMP . 'branch-' . uniqid() . '.csv';
        file_put_contents($path, $csv);
        $file = new UploadedFile($path, strlen($csv), UPLOAD_ERR_OK, 'branch.csv', 'text/csv');
        $this->configRequest(['files' => ['file' => $file]]);
        $this->post('/competencies/import', []);
        $this->assertResponseOk();
        $this->assertResponseContains('branch.csv is ready: 1 competencies to add');
        $this->assertFalse($this->fetchTable('Competencies')->exists(['key' => 'first-aid']));

        // The checked file waits in the session for the confirmation.
        $this->configRequest(['files' => []]);
        $this->session(['CompetencyImport' => ['content' => $csv, 'format' => 'csv', 'name' => 'branch.csv']]);
        $this->post('/competencies/import', ['confirm' => 1]);
        $this->assertRedirect('/competencies');
        $this->assertTrue($this->fetchTable('Competencies')->exists(['key' => 'first-aid']));
    }

    public function testCompetencyTablesGroupedListAndWarnings(): void
    {
        $this->signIn('competency_manager');
        $id = $this->id('CompetencyTables', 'employee');
        $this->get('/competency-tables');
        $this->assertResponseContains('Floor fire warden');
        $this->assertResponseContains('6 competencies');

        $this->get('/competency-tables/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('Respond to fire emergencies');
        // Operate at A: a psychomotor verb at an academic environment.
        $this->assertResponseContains('1 row differs from the environment guideline.');
        $this->get('/competency-tables/view/' . $id . '?view=list');
        $this->assertResponseContains('A psychomotor verb is usually demonstrated at S, O or P.');
    }

    public function testReaderSeesNoWarningsOrEditing(): void
    {
        $this->signIn('reader');
        $this->get('/competency-tables/view/' . $this->id('CompetencyTables', 'employee'));
        $this->assertResponseOk();
        $this->assertResponseNotContains('environment guideline');
        $this->assertResponseNotContains('>Edit<');
    }

    public function testManagerCreatesATableWithRows(): void
    {
        $this->signIn('competency_manager');
        $this->get('/competency-tables/add');
        $this->assertResponseOk();
        $this->assertResponseContains('data-pick="' . $this->id('Competencies', 'fire-classes') . '"');

        $env = fn(string $code) => (int)$this->fetchTable('PerformanceEnvironments')->find()->where(['code' => $code])->firstOrFail()->get('id');
        $this->post('/competency-tables/add', [
            'title' => 'Visitor',
            'job' => 'Anyone visiting the building',
            '_translations' => ['fr_CA' => ['title' => 'Visiteur']],
            'competency_table_items' => [
                ['competency_id' => $this->id('Competencies', 'evacuation-routes'), 'performance_environment_id' => $env('X')],
                ['competency_id' => $this->id('Competencies', 'fire-alarm'), 'performance_environment_id' => $env('X')],
            ],
        ]);
        $table = $this->fetchTable('CompetencyTables')->find()->contain(['CompetencyTableItems'])->where(['key' => 'visitor'])->firstOrFail();
        $this->assertRedirect('/competency-tables/view/' . $table->id);
        $this->assertSame([1, 2], array_map(fn($i) => $i->sort_order, $table->competency_table_items));

        // Reordered and one removed, in one save: one more revision.
        $this->post('/competency-tables/edit/' . $table->id, [
            'title' => 'Visitor',
            'competency_table_items' => [
                ['competency_id' => $this->id('Competencies', 'fire-alarm'), 'performance_environment_id' => $env('X')],
            ],
        ]);
        $items = $this->fetchTable('CompetencyTableItems')->find()->where(['competency_table_id' => $table->id])->all();
        $this->assertCount(1, $items);
        /** @var \App\Model\Behavior\RevisionsBehavior $revisions */
        $revisions = $this->fetchTable('CompetencyTables')->getBehavior('Revisions');
        $this->assertSame(2, $revisions->findRevisions($table->id)->count());

        // A row without an environment is refused.
        $this->post('/competency-tables/edit/' . $table->id, [
            'title' => 'Visitor',
            'competency_table_items' => [['competency_id' => $this->id('Competencies', 'fire-alarm'), 'performance_environment_id' => '']],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('could not be saved');
    }

    public function testGuestsReadTablesOnlyWithGuestAccess(): void
    {
        $id = $this->id('CompetencyTables', 'employee');
        $this->get('/competency-tables/view/' . $id);
        $this->assertRedirectContains('/login');

        Configure::write('LoCms.guestAccess', true);
        Configure::delete('CakeDC/Auth.permissions');
        $this->get('/competency-tables/view/' . $id);
        Configure::write('LoCms.guestAccess', false);
        $this->assertResponseOk();
        $this->assertResponseContains('List the classes of fire');
        $this->assertResponseNotContains('/competencies/view/');
    }

    public function testAiChecksAreJsonAndSayWhenOff(): void
    {
        $this->signIn('competency_manager');
        $this->post('/competencies/check-statement', ['verb_id' => $this->verb('c-list'), 'body' => 'the classes of fire']);
        $this->assertResponseCode(503);
        $this->assertContentType('application/json');

        putenv('AI_CONNECTION_1_TYPE=fixture');
        putenv('AI_CONNECTION_1_MODEL=recorded');
        putenv('AI_CATEGORY_ANALYSIS=1');
        FixtureProvider::queue('competency.statement_check', '{"verdict": "ok", "issues": [], "suggestion": {"verb": null, "body": null}}');
        $this->post('/competencies/check-statement', ['verb_id' => $this->verb('c-list'), 'body' => 'the classes of fire', 'parent_id' => $this->id('Competencies', 'use-extinguisher')]);
        $this->assertResponseOk();
        $this->assertResponseContains('"verdict":"ok"');
        $this->assertStringContainsString('Use a portable fire extinguisher', FixtureProvider::$received[0]->prompt);

        FixtureProvider::queue('competency_table.environment_check', '{"rows": []}');
        $this->post('/competency-tables/check-environments/' . $this->id('CompetencyTables', 'employee'));
        $this->assertResponseOk();
        $this->assertResponseContains('"rows":[]');

        $this->get('/competency-tables/view/' . $this->id('CompetencyTables', 'employee'));
        $this->assertResponseContains('id="environment-check"');
    }
}
