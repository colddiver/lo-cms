<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Behavior;

use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\SeededTestCase;
use Cake\I18n\I18n;

class TranslatableBehaviorTest extends SeededTestCase
{
    public function testReadsInCurrentLocaleWithFallback(): void
    {
        $verbs = $this->fetchTable('Verbs');

        $verb = $verbs->find()->where(['Verbs.key' => 'c-discuss'])->firstOrFail();
        $this->assertSame('Discuss', $verb->get('name'));
        $this->assertFalse($verb->get('_untranslated'));

        I18n::setLocale('fr_CA');
        $verb = $verbs->find()->where(['Verbs.key' => 'c-discuss'])->firstOrFail();
        $this->assertSame('Discuter', $verb->get('name'));
        $this->assertFalse($verb->get('_untranslated'));

        // A locale with no translation shows the reference text, flagged.
        I18n::setLocale('es_ES');
        $verb = $verbs->find()->where(['Verbs.key' => 'c-discuss'])->firstOrFail();
        $this->assertSame('Discuss', $verb->get('name'));
        $this->assertTrue($verb->get('_untranslated'));
    }

    public function testSavingInAnotherLocaleKeepsReferenceTextInMainTable(): void
    {
        $verbs = $this->fetchTable('Verbs');
        I18n::setLocale('fr_CA');
        $verb = $verbs->find()->where(['Verbs.key' => 'c-list'])->firstOrFail();
        $verb = $verbs->patchEntity($verb, ['sort_order' => 99]);
        $verbs->saveOrFail($verb);

        I18n::setLocale('en_CA');
        $verb = $verbs->find()->where(['Verbs.key' => 'c-list'])->firstOrFail();
        $this->assertSame('List', $verb->get('name'));
        $this->assertSame(99, $verb->get('sort_order'));
    }

    public function testFrenchReferenceRecordFallsBackToFrench(): void
    {
        $units = $this->fetchTable('Units');
        I18n::setLocale('fr_CA');
        $unit = $units->newEntity(['key' => 'ecole', 'name' => 'École des pompiers']);
        $units->saveOrFail($unit);
        $this->assertSame('fr_CA', $unit->get('reference_locale'));

        I18n::setLocale('en_CA');
        $unit = $units->get($unit->id);
        $this->assertSame('École des pompiers', $unit->get('name'));
        $this->assertTrue($unit->get('_untranslated'));

        $unit = $units->find('translations')->where(['Units.id' => $unit->id])->firstOrFail();
        $units->patchEntity($unit, ['_translations' => ['en_CA' => ['name' => 'Fire school']]]);
        $units->saveOrFail($unit);
        $unit = $units->get($unit->id);
        $this->assertSame('Fire school', $unit->get('name'));
        $this->assertFalse($unit->get('_untranslated'));
    }

    public function testAssociationTwoLevelsDownKeepsItsFlag(): void
    {
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        $find = fn() => $this->fetchTable('LearningObjects')->find()->contain(['Competencies' => ['Verbs']])
            ->where(['LearningObjects.title' => 'The classes of fire'])->firstOrFail()->get('competency');

        I18n::setLocale('fr_CA');
        $competency = $find();
        $this->assertSame('Énumérer', $competency->verb->get('name'));
        $this->assertFalse($competency->verb->get('_untranslated'));
        $this->assertFalse($competency->get('_untranslated'));

        I18n::setLocale('es_ES');
        $this->assertTrue($find()->verb->get('_untranslated'));
    }
}
