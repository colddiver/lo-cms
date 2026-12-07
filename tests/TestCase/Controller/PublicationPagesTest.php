<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Publication;
use App\Model\Table\PublicationsTable;
use App\Service\Competencies\ReferenceDataset;
use App\Service\Publications\Publisher;
use App\Test\TestCase\IntegrationCase;
use Cake\Core\Configure;
use Laminas\Diactoros\UploadedFile;

class PublicationPagesTest extends IntegrationCase
{
    private int $unit;

    private int $course;

    private string $dataDir;

    protected function setUp(): void
    {
        parent::setUp();
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        $this->unit = (int)$this->fetchTable('Units')->find()->where(['key' => 'training'])->firstOrFail()->get('id');
        $this->course = (int)$this->fetchTable('Courses')->find()->where(['code' => 'FFW-101'])->firstOrFail()->get('id');
        $this->dataDir = TMP . 'publication-test-' . uniqid() . DS;
        Configure::write('LoCms.dataDir', $this->dataDir);
    }

    protected function tearDown(): void
    {
        Configure::write('LoCms.dataDir', DATA_DIR);
        Configure::write('LoCms.guestAccess', false);
        foreach (glob($this->dataDir . '*' . DS . '*') ?: [] as $file) {
            unlink($file);
        }
        parent::tearDown();
    }

    private function instructor(): void
    {
        $user = $this->signIn('instructor', ['username' => 'instructor', 'email' => 'instructor@example.org']);
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $this->unit, 'role' => 'instructor']));
    }

    private function generate(string $type, string $release, string $locale = 'en_CA'): Publication
    {
        return (new Publisher())->publish($this->course, $type, $release, $locale);
    }

    private function latest(): Publication
    {
        /** @var \App\Model\Entity\Publication */
        return $this->fetchTable('Publications')->find()->contain(['PublicationItems'])->orderByDesc('id')->firstOrFail();
    }

    public function testInstructorGeneratesADraftWithItsBillOfMaterial(): void
    {
        $this->instructor();
        $this->get('/courses/view/' . $this->course);
        $this->assertResponseContains('id="publish-form"');
        $this->assertResponseContains('<option value="draft">');
        $this->assertResponseNotContains('<option value="official">');

        $this->post('/publications/add/' . $this->course, ['type' => 'instructor', 'release' => 'draft', 'locale' => 'en_CA']);
        $publication = $this->latest();
        $this->assertRedirect(['controller' => 'Publications', 'action' => 'view', $publication->id]);
        $this->assertTrue($publication->isDraft());
        $this->assertGreaterThan(3, $publication->pages);
        $this->assertStringStartsWith('%PDF', (string)file_get_contents(PublicationsTable::path($publication)));
        // The course, two activities, five learning objects and the exam, each at its revision.
        $this->assertSame(
            ['Courses', 'LearningActivities', 'LearningObjects', 'LearningObjects', 'LearningObjects', 'LearningActivities', 'LearningObjects', 'LearningObjects', 'Exams'],
            array_map(fn($i) => $i->get('source'), $publication->publication_items),
        );
        foreach ($publication->publication_items as $item) {
            $this->assertSame(1, $item->get('revision'));
        }

        $this->get('/publications/view/' . $publication->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Instructor Manual');
        $this->assertResponseContains('Bill of material');
        $this->assertResponseContains('Extinguishers: written test');
        $this->assertResponseContains('Delete the draft');

        $this->get('/publications/download/' . $publication->id);
        $this->assertResponseOk();
        $this->assertContentType('application/pdf');

        $this->post('/publications/add/' . $this->course, ['type' => 'reference', 'release' => 'official', 'locale' => 'en_CA']);
        $this->assertResponseCode(403);
    }

    public function testTheReferenceManualIncludesTheReferencesAndTheWorkbookNoExam(): void
    {
        $reference = $this->generate(Publication::REFERENCE, Publication::DRAFT);
        $sources = array_count_values(array_map(fn($i) => $i->get('source'), $reference->publication_items));
        $this->assertGreaterThan(0, $sources['ReferenceDocuments'] ?? 0);
        $this->assertArrayNotHasKey('Exams', $sources);

        $workbook = $this->generate(Publication::WORKBOOK, Publication::DRAFT);
        $sources = array_count_values(array_map(fn($i) => $i->get('source'), $workbook->publication_items));
        $this->assertArrayNotHasKey('Exams', $sources);
        $this->assertArrayNotHasKey('ReferenceDocuments', $sources);
        $this->assertSame(5, $sources['LearningObjects']);
    }

    public function testPublishersReleaseOfficialManualsAndTheCourseIsThenKept(): void
    {
        $this->signIn('publisher');
        $this->get('/courses/view/' . $this->course);
        $this->assertResponseContains('<option value="official">');
        $this->post('/publications/add/' . $this->course, ['type' => 'reference', 'release' => 'official', 'locale' => 'fr_CA']);
        $publication = $this->latest();
        $this->assertSame(Publication::OFFICIAL, $publication->release);
        $this->assertSame('fr_CA', $publication->locale);

        $this->post('/publications/delete/' . $publication->id);
        $this->assertResponseCode(403);
        $this->assertTrue($this->fetchTable('Courses')->inUse($this->fetchTable('Courses')->get($this->course)));
    }

    public function testReadersSeeOfficialReferenceManualsOnly(): void
    {
        $draft = $this->generate(Publication::REFERENCE, Publication::DRAFT);
        $official = $this->generate(Publication::REFERENCE, Publication::OFFICIAL);
        $manual = $this->generate(Publication::INSTRUCTOR, Publication::OFFICIAL);

        $this->signIn('reader');
        $this->get('/courses/view/' . $this->course);
        $this->assertResponseContains('/publications/view/' . $official->id);
        $this->assertResponseNotContains('/publications/view/' . $draft->id);
        $this->assertResponseNotContains('/publications/view/' . $manual->id);
        $this->assertResponseNotContains('id="publish-form"');

        $this->get('/publications/download/' . $official->id);
        $this->assertResponseOk();
        $this->get('/publications/view/' . $draft->id);
        $this->assertResponseCode(403);
        $this->get('/publications/download/' . $manual->id);
        $this->assertResponseCode(403);
    }

    public function testGuestsDownloadOfficialReferenceManualsWhenGuestAccessIsOn(): void
    {
        $official = $this->generate(Publication::REFERENCE, Publication::OFFICIAL);
        $manual = $this->generate(Publication::WORKBOOK, Publication::OFFICIAL);
        Configure::write('LoCms.guestAccess', true);
        $this->get('/publications/download/' . $official->id);
        $this->assertResponseOk();
        $this->get('/publications/download/' . $manual->id);
        $this->assertResponseCode(403);
    }

    public function testMissingTranslationsAndLicencePageAreWarnedAbout(): void
    {
        $object = $this->fetchTable('LearningObjects')->find()->where(['LearningObjects.title' => 'The PASS technique'])->firstOrFail();
        $this->fetchTable('LearningObjects')->getConnection()
            ->delete('learning_objects_translations', ['id' => $object->get('id'), 'locale' => 'fr_CA']);
        $this->fetchTable('Settings')->setValue(Publisher::LICENCE_SETTING, ['en_CA' => '© Example. All rights reserved.']);

        $french = $this->generate(Publication::WORKBOOK, Publication::DRAFT, 'fr_CA');
        $warnings = implode("\n", (array)$french->warnings);
        $this->assertStringContainsString('The PASS technique', $warnings);
        $this->assertStringContainsString('licence', $warnings);

        $english = $this->generate(Publication::WORKBOOK, Publication::DRAFT);
        $this->assertNull($english->warnings);
    }

    public function testAttachedImagesArePrintedFromTheDataDirectory(): void
    {
        $objects = $this->fetchTable('LearningObjects');
        $object = $objects->find()->where(['LearningObjects.title' => 'The PASS technique'])->firstOrFail();
        $png = (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $path = TMP . 'pass-' . uniqid() . '.png';
        file_put_contents($path, $png);
        /** @var \App\Model\Table\AttachmentsTable $attachments */
        $attachments = $this->fetchTable('Attachments');
        $attachments->store(new UploadedFile($path, strlen($png), UPLOAD_ERR_OK, 'pass.png', 'image/png'), 'LearningObjects', (int)$object->get('id'));
        $object->set('workbook_information', "Practise the four steps.\n\n![The four steps](attachment:pass.png)");
        $objects->saveOrFail($object);

        $workbook = $this->generate(Publication::WORKBOOK, Publication::DRAFT);
        $this->assertStringContainsString('/Subtype /Image', (string)file_get_contents(PublicationsTable::path($workbook)));
    }

    public function testDeletingADraftOrItsCourseRemovesTheFile(): void
    {
        $this->instructor();
        $draft = $this->generate(Publication::WORKBOOK, Publication::DRAFT);
        $path = PublicationsTable::path($draft);
        $this->assertFileExists($path);
        $this->post('/publications/delete/' . $draft->id);
        $this->assertRedirect();
        $this->assertFileDoesNotExist($path);

        $another = $this->generate(Publication::WORKBOOK, Publication::DRAFT);
        $path = PublicationsTable::path($another);
        $curricula = $this->fetchTable('Curricula');
        $curricula->deleteAll([]);
        $courses = $this->fetchTable('Courses');
        $courses->deleteOrFail($courses->get($this->course));
        $this->assertFileDoesNotExist($path);
    }

    public function testAdministratorsSetTheLicencePage(): void
    {
        $this->signIn('admin');
        $this->get('/admin/publications/settings');
        $this->assertResponseOk();
        $this->post('/admin/publications/settings', ['licence' => ['en_CA' => ' © Example ', 'fr_CA' => '']]);
        $this->assertRedirect();
        $this->assertSame(['en_CA' => '© Example'], $this->fetchTable('Settings')->getValue(Publisher::LICENCE_SETTING));
    }
}
