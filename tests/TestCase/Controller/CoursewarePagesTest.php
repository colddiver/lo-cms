<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Ai\Provider\FixtureProvider;
use App\Model\Behavior\TranslationStatusBehavior as Status;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\IntegrationCase;
use Cake\Core\Configure;
use Cake\I18n\I18n;
use Laminas\Diactoros\UploadedFile;

class CoursewarePagesTest extends IntegrationCase
{
    private int $unit;
    private int $otherUnit;
    private string $dataDir;

    protected function setUp(): void
    {
        parent::setUp();
        (new ReferenceDataset())->load();
        $units = $this->fetchTable('Units');
        $this->unit = (int)$units->find()->where(['key' => 'training'])->firstOrFail()->get('id');
        $this->otherUnit = (int)$units->saveOrFail($units->newEntity(['key' => 'other', 'name' => 'Other unit']))->get('id');
        $this->dataDir = TMP . 'courseware-test-' . uniqid() . DS;
        Configure::write('LoCms.dataDir', $this->dataDir);
        FixtureProvider::reset();
    }

    protected function tearDown(): void
    {
        foreach (['AI_CONNECTION_1_TYPE', 'AI_CONNECTION_1_MODEL', 'AI_CATEGORY_TRANSLATION', 'AI_CATEGORY_DRAFTING'] as $name) {
            putenv($name);
        }
        Configure::write('LoCms.dataDir', DATA_DIR);
        foreach (glob($this->dataDir . 'attachments' . DS . '*') ?: [] as $file) {
            unlink($file);
        }
        parent::tearDown();
    }

    private function instructor(?int $unit = null, string $name = 'instructor'): void
    {
        $user = $this->signIn('instructor', ['username' => $name, 'email' => $name . '@example.org']);
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $unit ?? $this->unit, 'role' => 'instructor']));
    }

    private function competency(string $key): int
    {
        return (int)$this->fetchTable('Competencies')->find()->where(['key' => $key])->firstOrFail()->get('id');
    }

    private function learningObject(array $data = []): int
    {
        $table = $this->fetchTable('LearningObjects');
        $entity = $table->newEntity($data + [
            'title' => 'The classes of fire',
            'competency_id' => $this->competency('fire-classes'),
            'reference_information' => 'Fires are grouped by **what burns**.',
            'instructor_information' => 'Ask each learner to name a class.',
            'units' => ['_ids' => [$this->unit]],
            '_translations' => ['fr_CA' => ['title' => 'Les classes de feux', 'reference_information' => 'Les feux sont classés selon ce qui brûle.']],
        ]);

        return (int)$table->saveOrFail($entity)->get('id');
    }

    private function enableAi(): void
    {
        putenv('AI_CONNECTION_1_TYPE=fixture');
        putenv('AI_CONNECTION_1_MODEL=recorded');
        putenv('AI_CATEGORY_TRANSLATION=1');
        putenv('AI_CATEGORY_DRAFTING=1');
    }

    public function testInstructorWritesAReferenceAndALearningObjectThatIncludesIt(): void
    {
        $this->instructor();
        $this->get('/references/add');
        $this->assertResponseOk();
        $this->post('/references/add', [
            'title' => 'Fire classes chart',
            'content' => "Class A: ordinary combustibles.\n\nClass B: flammable liquids.",
            'reference_locale' => 'en_CA',
            'units' => ['_ids' => [$this->unit]],
        ]);
        $reference = $this->fetchTable('ReferenceDocuments')->find()->firstOrFail();
        $this->assertRedirect('/references/view/' . $reference->id);

        $this->get('/learning-objects/add');
        $this->assertResponseOk();
        $this->assertResponseContains('Fire classes chart');
        $this->post('/learning-objects/add', [
            'title' => 'The classes of fire',
            'competency_id' => $this->competency('fire-classes'),
            'reference_information' => '## Why it matters',
            'instructor_information' => 'Ask each learner to name a class.',
            'learning_object_references' => [['reference_document_id' => $reference->id]],
            'units' => ['_ids' => [$this->unit]],
            '_translations' => ['fr_CA' => ['title' => 'Les classes de feux']],
        ]);
        $object = $this->fetchTable('LearningObjects')->find()->firstOrFail();
        $this->assertRedirect('/learning-objects/view/' . $object->id);

        $this->get('/learning-objects/view/' . $object->id);
        $this->assertResponseOk();
        $this->assertResponseContains('List the classes of fire');
        $this->assertResponseContains('<h4>Why it matters</h4>');
        $this->assertResponseContains('Class B: flammable liquids.');
        $this->assertResponseContains('Ask each learner to name a class.');
        $this->assertResponseContains('>Edit<');

        $this->get('/references/view/' . $reference->id);
        $this->assertResponseContains('The classes of fire');

        // The competency page lists it, and the competency can no longer be deleted.
        $competencies = $this->fetchTable('Competencies');
        $this->get('/competencies/view/' . $this->competency('fire-classes'));
        $this->assertResponseContains('/learning-objects/view/' . $object->id);
        $this->assertTrue($competencies->inUse($competencies->get($this->competency('fire-classes'))));
        $this->post('/references/delete/' . $reference->id);
        $this->assertTrue($this->fetchTable('ReferenceDocuments')->exists(['id' => $reference->id]), 'An included reference is not deleted');
    }

    public function testAUnitIsRequiredAndOnlyYourOwn(): void
    {
        $this->instructor();
        $this->post('/references/add', ['title' => 'No unit', 'units' => ['_ids' => []]]);
        $this->assertResponseOk();
        $this->assertResponseContains('Choose at least one unit.');
        $this->post('/references/add', ['title' => 'Not mine', 'units' => ['_ids' => [$this->otherUnit]]]);
        $this->assertResponseContains('You can only choose units you are an instructor of.');
        $this->assertSame(0, $this->fetchTable('ReferenceDocuments')->find()->count());
    }

    public function testReadersSeeReferenceInformationButNotInstructorContent(): void
    {
        $id = $this->learningObject();
        $this->signIn('reader');
        $this->get('/learning-objects/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('what burns');
        $this->assertResponseNotContains('Ask each learner');
        $this->assertResponseContains('shown to instructors of this document');
        $this->assertResponseNotContains('>Edit<');
        $this->get('/learning-objects/edit/' . $id);
        $this->assertResponseCode(403);
        $this->get('/learning-objects/revisions/' . $id);
        $this->assertResponseCode(403);

        $this->get('/learning-activities');
        $this->assertResponseOk();
        $this->assertResponseContains('Only instructors of a unit see these documents');
        $this->get('/learning-activities/add');
        $this->assertResponseCode(403);
    }

    public function testFrenchReaderSeesTheTranslationAndTheFallback(): void
    {
        $id = $this->learningObject(['instructor_information' => null]);
        $this->signIn('reader', ['locale' => 'fr_CA']);
        $this->get('/learning-objects/view/' . $id);
        $this->assertResponseContains('Les classes de feux');
        $this->assertResponseContains('Les feux sont classés');
        $this->get('/learning-objects');
        $this->assertResponseContains('Les classes de feux');
    }

    public function testInstructorsOfAnotherUnitReadButDoNotEdit(): void
    {
        $id = $this->learningObject();
        $this->instructor($this->otherUnit, 'elsewhere');
        $this->get('/learning-objects/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseNotContains('Ask each learner');
        $this->get('/learning-objects/edit/' . $id);
        $this->assertResponseCode(403);
        $this->post('/learning-objects/retire/' . $id);
        $this->assertResponseCode(403);
    }

    public function testDraftsLeaveThePublishedVersionAlone(): void
    {
        $id = $this->learningObject();
        $this->instructor();
        $this->get('/learning-objects/edit/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('data-lock-source="LearningObjects"');

        $data = [
            'title' => 'The classes of fire',
            'competency_id' => $this->competency('fire-classes'),
            'reference_information' => 'A new version, not ready.',
            'units' => ['_ids' => [$this->unit]],
        ];
        $this->post('/learning-objects/edit/' . $id, $data + ['save_draft' => '1']);
        $this->assertRedirect('/learning-objects/view/' . $id);
        $this->assertStringContainsString('what burns', (string)$this->fetchTable('LearningObjects')->get($id)->get('reference_information'));

        $this->get('/learning-objects/view/' . $id);
        $this->assertResponseContains('A draft (revision 2');
        $this->get('/learning-objects/edit/' . $id . '?draft=2');
        $this->assertResponseContains('A new version, not ready.');
        $this->assertResponseContains('You are editing the draft (revision 2)');

        $this->post('/learning-objects/edit/' . $id, $data + ['revision_comment' => 'Ready']);
        $this->assertSame('A new version, not ready.', $this->fetchTable('LearningObjects')->get($id)->get('reference_information'));
        // Changing the reference outdates the French translation.
        $statuses = $this->fetchTable('LearningObjects')->getBehavior('TranslationStatus')->statuses($id);
        $this->assertSame(Status::OUTDATED, $statuses['fr_CA']['status']);
        $this->get('/learning-objects/edit/' . $id);
        $this->assertResponseContains('What changed in the reference since this translation');
        $this->assertResponseContains('<ins>');

        $this->get('/learning-objects/revisions/' . $id);
        $this->assertResponseContains('Ready');
        $this->assertResponseContains('Restore');
    }

    public function testActivitiesAndExams(): void
    {
        $object = $this->learningObject();
        $this->instructor();
        $lookups = $this->fetchTable('Lookups');
        $method = $lookups->find()->where(['type' => 'learning_strategy', 'parent_id IS NOT' => null])->firstOrFail();
        $resource = $lookups->find()->where(['type' => 'resource'])->firstOrFail();
        $environment = $this->fetchTable('PerformanceEnvironments')->find()->where(['code' => 'S'])->firstOrFail();

        $this->get('/learning-activities/add');
        $this->assertResponseOk();
        $this->post('/learning-activities/add', [
            'title' => 'Extinguisher practice',
            'performance_environment_id' => $environment->id,
            'delivery_minutes' => '45',
            'aim' => 'Put out a small practice fire.',
            'strategies' => ['_ids' => ['', $method->id]],
            'resources' => ['_ids' => ['', $resource->id]],
            'learning_activity_objects' => [['learning_object_id' => $object]],
            'units' => ['_ids' => [$this->unit]],
        ]);
        $activity = $this->fetchTable('LearningActivities')->find()->firstOrFail();
        $this->assertRedirect('/learning-activities/view/' . $activity->id);
        $this->get('/learning-activities/view/' . $activity->id);
        $this->assertResponseContains('45 minutes');
        $this->assertResponseContains((string)$method->get('name'));
        $this->assertResponseContains((string)$resource->get('name'));
        $this->assertResponseContains('The classes of fire');
        $this->get('/learning-objects/view/' . $object);
        $this->assertResponseContains('Extinguisher practice');

        $this->post('/exams/add', [
            'title' => 'Fire safety quiz',
            'learner_copy' => '1. Name the class of a grease fire.',
            'answer_key' => '1. Class K.',
            'competencies' => ['_ids' => [$this->competency('fire-classes')]],
            'units' => ['_ids' => [$this->unit]],
        ]);
        $exam = $this->fetchTable('Exams')->find()->firstOrFail();
        $this->get('/exams/view/' . $exam->id);
        $this->assertResponseContains('Class K.');
        $this->assertResponseContains('List the classes of fire');

        $this->signIn('reader', ['username' => 'reader2', 'email' => 'r2@example.org']);
        $this->get('/exams/view/' . $exam->id);
        $this->assertResponseCode(403);
        $this->get('/learning-objects/view/' . $object);
        $this->assertResponseNotContains('Extinguisher practice');
    }

    public function testAttachmentsAreCheckedServedAndRemoved(): void
    {
        $id = $this->learningObject(['reference_information' => "See the chart.\n\n![Fire classes chart](attachment:chart.png)\n\n[Missing](attachment:gone.pdf)"]);
        $this->instructor();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $path = TMP . 'chart-' . uniqid() . '.png';
        file_put_contents($path, $png);
        $this->configRequest(['files' => ['file' => new UploadedFile($path, strlen($png), UPLOAD_ERR_OK, 'chart.png', 'image/png')]]);
        $this->post('/attachments/add', ['source' => 'LearningObjects', 'foreign_key' => $id, 'description' => 'Fire classes chart']);
        $this->assertRedirectContains('/learning-objects/view/' . $id);
        $attachment = $this->fetchTable('Attachments')->find()->firstOrFail();
        $this->assertSame('image/png', $attachment->get('media_type'));
        $this->assertFileExists($this->dataDir . 'attachments' . DS . $attachment->get('stored_name'));

        $this->_request = [];
        $this->signIn('reader', ['username' => 'reader3', 'email' => 'r3@example.org']);
        $this->get('/learning-objects/view/' . $id);
        $this->assertResponseContains('src="/attachments/view/' . $attachment->id . '"');
        $this->assertResponseContains('alt="Fire classes chart"');
        $this->assertResponseContains('[missing attachment: gone.pdf]');
        $this->get('/attachments/view/' . $attachment->id);
        $this->assertResponseOk();
        $this->assertContentType('image/png');
        $this->assertHeaderContains('Content-Security-Policy', 'sandbox');

        $this->instructor(null, 'instructor2');
        $this->post('/attachments/delete/' . $attachment->id);
        $this->assertSame(0, $this->fetchTable('Attachments')->find()->count());
        $this->assertFileDoesNotExist($this->dataDir . 'attachments' . DS . $attachment->get('stored_name'));
    }

    public function testGuestsReadLearningObjectsOnlyWithGuestAccess(): void
    {
        $id = $this->learningObject();
        $this->get('/learning-objects/view/' . $id);
        $this->assertRedirectContains('/login');
        Configure::write('LoCms.guestAccess', true);
        Configure::delete('CakeDC/Auth.permissions');
        $this->get('/learning-objects/view/' . $id);
        Configure::write('LoCms.guestAccess', false);
        $this->assertResponseOk();
        $this->assertResponseContains('what burns');
        $this->assertResponseNotContains('Ask each learner');
    }

    public function testEditingInFrenchKeepsTheReferenceTextInItsColumn(): void
    {
        $id = $this->learningObject();
        $this->instructor();
        $this->fetchTable('Users')->updateAll(['locale' => 'fr_CA'], ['username' => 'instructor']);
        $this->session(['Auth' => $this->fetchTable('Users')->find()->where(['username' => 'instructor'])->firstOrFail()]);

        $this->get('/learning-objects/edit/' . $id);
        $this->assertResponseOk();
        $this->assertMatchesRegularExpression('/name="title"[^>]*value="The classes of fire"/', (string)$this->_response->getBody());
        $this->assertMatchesRegularExpression('/name="_translations\[fr_CA\]\[title\]"[^>]*value="Les classes de feux"/', (string)$this->_response->getBody());

        $this->post('/learning-objects/edit/' . $id, [
            'title' => 'The classes of fires',
            'reference_locale' => 'en_CA',
            'competency_id' => $this->competency('fire-classes'),
            'units' => ['_ids' => [$this->unit]],
            '_translations' => ['fr_CA' => ['title' => 'Les classes de feux']],
        ]);
        $saved = $this->fetchTable('LearningObjects')->find('translations', locale: 'zxx')->where(['LearningObjects.id' => $id])->firstOrFail();
        $this->assertSame('The classes of fires', $saved->get('title'));
        $this->assertSame('Les classes de feux', $saved->get('_translations')['fr_CA']->get('title'));

        // Revisions record the reference text too, whatever the language of the save.
        I18n::setLocale('fr_CA');
        $snapshot = $this->fetchTable('LearningObjects')->getBehavior('Revisions')->snapshot($id);
        I18n::setLocale('en_CA');
        $this->assertSame('The classes of fires', $snapshot['title']);
    }

    public function testAiTranslationFillsTheFormAndIsCheckedByCode(): void
    {
        $id = $this->learningObject();
        $this->instructor();
        $this->enableAi();
        $glossary = $this->fetchTable('GlossaryTerms');
        $glossary->saveOrFail($glossary->newEntity(['term' => 'classes of fire', 'reference_locale' => 'en_CA', '_translations' => ['fr_CA' => ['term' => 'classes de feux']]]));

        $this->get('/learning-objects/edit/' . $id);
        $this->assertResponseContains('data-ai="translate"');

        FixtureProvider::queue('courseware.translate', json_encode(['title' => 'Les classes de feux', 'reference_information' => 'Voir le ![tableau](attachment:chart.png).']));
        $this->post('/learning-objects/translate/' . $id, [
            'locale' => 'fr_CA',
            'reference_locale' => 'en_CA',
            'reference' => ['title' => 'The classes of fire', 'reference_information' => 'See the ![chart](attachment:chart.png).', 'instructor_information' => '', 'workbook_information' => ''],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('"title":"Les classes de feux"');
        $prompt = FixtureProvider::$received[0]->prompt;
        $this->assertStringContainsString('classes of fire => classes de feux', $prompt);
        $this->assertStringNotContainsString('instructor_information', $prompt);

        // A translation that loses the attachment link is refused.
        FixtureProvider::queue('courseware.translate', json_encode(['title' => 'Les classes de feux', 'reference_information' => 'Voir le tableau.']));
        $this->post('/learning-objects/translate/' . $id, [
            'locale' => 'fr_CA',
            'reference' => ['title' => 'The classes of fire', 'reference_information' => 'See the ![chart](attachment:chart.png).'],
        ]);
        $this->assertResponseCode(503);
        $this->assertResponseContains('did not pass the checks');

        // Saved as produced by a model: needs review.
        $this->post('/learning-objects/edit/' . $id, [
            'title' => 'The classes of fire',
            'competency_id' => $this->competency('fire-classes'),
            'units' => ['_ids' => [$this->unit]],
            '_translations' => ['fr_CA' => ['title' => 'Les classes de feu']],
            'translation_review' => ['fr_CA' => '1'],
            'ai_run_id' => (string)$this->fetchTable('AiRuns')->find()->firstOrFail()->get('id'),
        ]);
        $this->assertSame(Status::REVIEW, $this->fetchTable('LearningObjects')->getBehavior('TranslationStatus')->statuses($id)['fr_CA']['status']);
        $revision = $this->fetchTable('LearningObjects')->getBehavior('Revisions')->findRevisions($id)->firstOrFail();
        $this->assertNotNull($revision->get('ai_run_id'));

        // Ticking "I have reviewed this translation", with no other change, makes it current.
        $this->post('/learning-objects/edit/' . $id, [
            'title' => 'The classes of fire',
            'competency_id' => $this->competency('fire-classes'),
            'units' => ['_ids' => [$this->unit]],
            '_translations' => ['fr_CA' => ['title' => 'Les classes de feu']],
            'translation_review' => ['fr_CA' => '0'],
        ]);
        $this->assertSame(Status::CURRENT, $this->fetchTable('LearningObjects')->getBehavior('TranslationStatus')->statuses($id)['fr_CA']['status']);
    }

    public function testAiDraftingAndExamsStayInHouse(): void
    {
        $this->instructor();
        $this->enableAi();
        FixtureProvider::queue('learning_object.draft', json_encode([
            'reference_information' => '## Classes', 'instructor_information' => 'Show the chart.', 'workbook_information' => '1. Name each class.',
        ]));
        $this->post('/learning-objects/draft', ['competency_id' => $this->competency('fire-classes'), 'reference_locale' => 'en_CA']);
        $this->assertResponseOk();
        $this->assertResponseContains('Show the chart.');
        $this->assertStringContainsString('List the classes of fire', FixtureProvider::$received[0]->prompt);

        $this->get('/exams/add');
        $this->assertResponseNotContains('data-ai-draft="exam-items"');
        $this->post('/exams/draft-items', ['competencies' => [$this->competency('fire-classes')]]);
        $this->assertResponseCode(503);
    }
}
