<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Behavior\TranslationStatusBehavior as Status;
use App\Model\Table\LearningObjectsTable;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\SeededTestCase;
use Cake\I18n\I18n;

class DocumentsTableTest extends SeededTestCase
{
    private LearningObjectsTable $objects;
    private int $unit;
    private int $sub;

    protected function setUp(): void
    {
        parent::setUp();
        (new ReferenceDataset())->load();
        /** @var \App\Model\Table\LearningObjectsTable $objects */
        $objects = $this->fetchTable('LearningObjects');
        $this->objects = $objects;
        $this->unit = (int)$this->fetchTable('Units')->find()->firstOrFail()->get('id');
        $this->sub = (int)$this->fetchTable('Competencies')->find()->where(['key' => 'fire-classes'])->firstOrFail()->get('id');
    }

    private function reference(string $title = 'Fire classes chart'): int
    {
        $refs = $this->fetchTable('ReferenceDocuments');

        return (int)$refs->saveOrFail($refs->newEntity(['title' => $title, 'content' => 'Class A: ordinary combustibles.', 'units' => ['_ids' => [$this->unit]]]))->get('id');
    }

    private function object(array $data = []): int
    {
        $entity = $this->objects->newEntity($data + [
            'title' => 'The classes of fire',
            'competency_id' => $this->sub,
            'reference_information' => 'Fires are grouped by what burns.',
            'units' => ['_ids' => [$this->unit]],
            '_translations' => ['fr_CA' => ['title' => 'Les classes de feux', 'reference_information' => 'Les feux sont classés selon ce qui brûle.']],
        ]);

        return (int)$this->objects->saveOrFail($entity)->get('id');
    }

    private function load(int $id)
    {
        return $this->objects->find('translations')->contain(['Units', 'LearningObjectReferences'])->where(['LearningObjects.id' => $id])->firstOrFail();
    }

    public function testNeedsAUnitAndASubCompetency(): void
    {
        $entity = $this->objects->newEntity(['title' => 'No unit', 'competency_id' => $this->sub]);
        $this->assertFalse($this->objects->save($entity));
        $this->assertArrayHasKey('units', $entity->getErrors());

        $specific = (int)$this->fetchTable('Competencies')->find()->where(['level' => 'specific'])->firstOrFail()->get('id');
        $entity = $this->objects->newEntity(['title' => 'Too broad', 'competency_id' => $specific, 'units' => ['_ids' => [$this->unit]]]);
        $this->assertFalse($this->objects->save($entity));
        $this->assertArrayHasKey('competency_id', $entity->getErrors());
    }

    public function testTranslationsGoOutdatedUnlessTheChangeIsMinor(): void
    {
        $id = $this->object();
        $this->assertSame(['fr_CA' => ['status' => Status::CURRENT, 'from' => 1]], $this->objects->translationStatus()->statuses($id));

        $this->objects->saveOrFail($this->objects->patchEntity($this->load($id), ['reference_information' => 'Fires are grouped by fuel.']), ['minorChange' => true]);
        $this->assertSame(['status' => Status::CURRENT, 'from' => 2], $this->objects->translationStatus()->statuses($id)['fr_CA']);

        $this->objects->saveOrFail($this->objects->patchEntity($this->load($id), ['reference_information' => 'Fires are grouped by the fuel that burns.']));
        $this->assertSame(['status' => Status::OUTDATED, 'from' => 2], $this->objects->translationStatus()->statuses($id)['fr_CA']);

        I18n::setLocale('fr_CA');
        $read = $this->fetchTable('LearningObjects')->get($id);
        $this->assertSame('Les classes de feux', $read->title);
        $this->assertSame(Status::OUTDATED, $read->translation_status);
        I18n::setLocale('en_CA');

        $this->objects->saveOrFail(
            $this->objects->patchEntity($this->load($id), ['_translations' => ['fr_CA' => ['reference_information' => 'Les feux sont classés selon le combustible.']]]),
            ['translationReview' => ['fr_CA']],
        );
        $this->assertSame(['status' => Status::REVIEW, 'from' => 4], $this->objects->translationStatus()->statuses($id)['fr_CA']);
    }

    public function testRevisionsKeepLinksAndRestoreThem(): void
    {
        $first = $this->reference();
        $second = $this->reference('Extinguisher labels');
        $id = $this->object(['learning_object_references' => [['reference_document_id' => $first]]]);
        $this->objects->saveOrFail($this->objects->patchEntity($this->load($id), [
            'learning_object_references' => [['reference_document_id' => $second], ['reference_document_id' => $first], ['reference_document_id' => $second]],
        ], ['associated' => ['LearningObjectReferences', 'Units']]));
        $links = $this->fetchTable('LearningObjectReferences')->find()->where(['learning_object_id' => $id])->orderByAsc('sort_order')->all()->extract('reference_document_id')->toList();
        $this->assertSame([$second, $first], $links);

        $snapshot = $this->objects->revisions()->findRevisions($id)->firstOrFail()->data();
        $this->assertArrayNotHasKey('translation_status', $snapshot['_translations']['fr_CA']);
        $this->assertSame([$this->unit], array_column($snapshot['units'], 'id'));

        $this->objects->revisions()->restoreRevision($id, 1);
        $links = $this->fetchTable('LearningObjectReferences')->find()->where(['learning_object_id' => $id])->all()->extract('reference_document_id')->toList();
        $this->assertSame([$first], $links);
        $this->assertSame([$this->unit], $this->load($id)->unitIds());
    }

    public function testUsedDocumentsCannotBeDeleted(): void
    {
        $ref = $this->reference();
        $this->object(['learning_object_references' => [['reference_document_id' => $ref]]]);
        $refs = $this->fetchTable('ReferenceDocuments');
        $this->assertFalse($refs->delete($refs->get($ref)));
        $this->assertTrue($refs->delete($refs->get($this->reference('Unused'))));
    }

    public function testListingFiltersByUnitRetiredAndWords(): void
    {
        $id = $this->object();
        $this->assertSame(1, $this->objects->find('listing', search: 'feux classes')->count());
        $this->assertSame(1, $this->objects->find('listing', search: 'CLASSES')->count());
        $this->assertSame(0, $this->objects->find('listing', search: 'pump')->count());
        $this->assertSame(1, $this->objects->find('listing', units: [$this->unit])->count());
        $this->assertSame(0, $this->objects->find('listing', units: [])->count());
        $entity = $this->objects->get($id);
        $entity->set('active', false);
        $this->objects->saveOrFail($entity);
        $this->assertSame(0, $this->objects->find('listing')->count());
        $this->assertSame(1, $this->objects->find('listing', retired: true)->count());
    }
}
