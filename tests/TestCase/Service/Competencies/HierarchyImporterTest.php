<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Competencies;

use App\Service\Competencies\HierarchyImporter;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\SeededTestCase;

class HierarchyImporterTest extends SeededTestCase
{
    private const JSON = <<<'JSON'
{"language": "en", "competencies": [
  {"level": "area", "key": "safety", "label": {"en": "Workplace safety", "fr": "Sécurité au travail"}, "children": [
    {"key": "fire", "label": {"en": "Respond to fire emergencies"}, "children": [
      {"key": "extinguisher", "label": {"en": "Use a portable fire extinguisher"}, "children": [
        {"key": "classes", "verb": "c-list", "body": {"en": "the classes of fire", "fr": "les classes de feux"}}
      ]}
    ]}
  ]}
]}
JSON;

    public function testJsonImportCreatesThenLeavesUnchanged(): void
    {
        $result = (new HierarchyImporter())->read(self::JSON, 'json')->apply();
        $this->assertSame([], $result['errors']);
        $this->assertSame(4, $result['create']);
        $classes = $this->fetchTable('Competencies')->find('translations')->contain(['Verbs'])->where(['Competencies.key' => 'classes'])->firstOrFail();
        $this->assertSame('sub', $classes->get('level'));
        $this->assertSame('List the classes of fire', $classes->text);
        $this->assertSame('les classes de feux', $classes->get('_translations')['fr_CA']->get('body'));

        $again = (new HierarchyImporter())->read(self::JSON, 'json')->apply();
        $this->assertSame(['errors' => [], 'create' => 0, 'update' => 0, 'unchanged' => 4], $again);
    }

    public function testCsvUpdatesByKey(): void
    {
        (new HierarchyImporter())->read(self::JSON, 'json')->apply();
        $csv = "key,parent,level,verb,label_en,body_en,body_fr\n"
            . "classes,extinguisher,,c-name,,the four classes of fire,les quatre classes de feux\n"
            . "pass,extinguisher,sub,c-describe,,the PASS technique,\n";
        $result = (new HierarchyImporter())->read($csv, 'csv')->apply();
        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['create']);
        $this->assertSame(1, $result['update']);
        $classes = $this->fetchTable('Competencies')->find()->contain(['Verbs'])->where(['Competencies.key' => 'classes'])->firstOrFail();
        $this->assertSame('Name the four classes of fire', $classes->text);
    }

    public function testProblemsPreventTheWholeImport(): void
    {
        $csv = "key,parent,verb,label_en,body_en\n"
            . "area-1,,,An area,\n"
            . "bad-parent,nowhere,,Something,\n"
            . "sub-1,area-1,c-list,,a body\n"
            . "verbless,area-1,,A general competency,\n"
            . "verbless,area-1,,Twice,\n";
        $plan = (new HierarchyImporter())->read($csv, 'csv')->plan();
        $errors = implode("\n", $plan['errors']);
        $this->assertStringContainsString('"nowhere"', $errors);
        $this->assertStringContainsString('appears twice', $errors);
        $this->assertSame(0, $plan['create']);

        $result = (new HierarchyImporter())->read("key,parent,verb,body_en\nx,,c-nope,a body\n", 'csv')->apply();
        $this->assertNotEmpty($result['errors']);
        $this->assertSame(0, $this->fetchTable('Competencies')->find()->count());
    }

    public function testUnknownVerbAndMissingText(): void
    {
        $json = '{"competencies": [{"key": "a", "label": {"en": "A"}, "children": [{"key": "g", "label": {"en": "G"}, "children": [
            {"key": "s", "label": {"en": "S"}, "children": [{"key": "x", "verb": "c-nope", "body": {"en": "y"}}, {"key": "z", "verb": "c-list"}]}]}]}]}';
        $errors = implode("\n", (new HierarchyImporter())->read($json, 'json')->plan()['errors']);
        $this->assertStringContainsString('unknown verb "c-nope"', $errors);
        $this->assertStringContainsString('"z" has no text', $errors);
        $this->assertStringContainsString('not valid JSON', implode('', (new HierarchyImporter())->read('{', 'json')->plan()['errors']));
    }

    public function testReferenceDatasetLoadsOnce(): void
    {
        $this->assertSame(['competencies' => 18, 'tables' => 2], (new ReferenceDataset())->load());
        $this->assertSame(['competencies' => 0, 'tables' => 0], (new ReferenceDataset())->load());
        $warden = $this->fetchTable('CompetencyTables')->find()->contain(['CompetencyTableItems'])->where(['key' => 'floor-fire-warden'])->firstOrFail();
        $this->assertCount(11, $warden->get('competency_table_items'));
    }

    public function testReferenceCoursewareLoadsOnceWithItsLinksAndFrench(): void
    {
        $dataset = new ReferenceDataset();
        $dataset->load();
        $this->assertSame(
            ['references' => 2, 'learning_objects' => 5, 'learning_activities' => 2, 'exams' => 1, 'courses' => 1, 'staffing_processes' => 1, 'external_trainings' => 1, 'curricula' => 1],
            $dataset->loadCourseware(),
        );
        $this->assertSame(
            ['references' => 0, 'learning_objects' => 0, 'learning_activities' => 0, 'exams' => 0, 'courses' => 0, 'staffing_processes' => 0, 'external_trainings' => 0, 'curricula' => 0],
            $dataset->loadCourseware(),
        );

        $objects = $this->fetchTable('LearningObjects');
        $classes = $objects->find('translations')->contain(['LearningObjectReferences', 'Competencies'])->where(['LearningObjects.title' => 'The classes of fire'])->firstOrFail();
        $this->assertSame('fire-classes', $classes->get('competency')->get('key'));
        $this->assertCount(1, $classes->get('learning_object_references'));
        $this->assertSame('Les classes de feux', $classes->get('_translations')['fr_CA']->get('title'));
        $this->assertSame('current', $objects->getBehavior('TranslationStatus')->statuses($classes->id)['fr_CA']['status']);

        $briefing = $this->fetchTable('LearningActivities')->find()->contain(['LearningActivityObjects', 'Strategies', 'Resources'])->where(['LearningActivities.title' => 'Extinguisher briefing'])->firstOrFail();
        $this->assertCount(3, $briefing->get('learning_activity_objects'));
        $this->assertCount(2, $briefing->get('strategies'));
        $this->assertCount(3, $this->fetchTable('Exams')->find()->contain(['Competencies'])->firstOrFail()->get('competencies'));
    }
}
