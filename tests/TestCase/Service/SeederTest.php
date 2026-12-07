<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\I18n\Locales;
use App\Service\Seeder;
use App\Test\TestCase\SeededTestCase;

class SeederTest extends SeededTestCase
{
    public function testSeedIsCompleteAndIdempotent(): void
    {
        $this->assertSame(3, $this->fetchTable('VerbDomains')->find()->count());
        $this->assertSame(6, $this->fetchTable('PerformanceEnvironments')->find()->count());
        $this->assertSame(['en_CA' => 'English', 'fr_CA' => 'Français'], Locales::active());
        $this->assertSame('en_CA', Locales::default());

        $verbs = $this->fetchTable('Verbs');
        $count = $verbs->find()->count();
        // Every verb has a French name and definition.
        $translated = $verbs->getBehavior('Translate')->getStrategy()->getTranslationTable()->find()->where(['locale' => 'fr_CA', 'name IS NOT' => null, 'definition IS NOT' => null])->count();
        $this->assertSame($count, $translated);
        // Ranks for cognitive verbs only, complexity for psychomotor only.
        $this->assertSame(0, $verbs->find()->contain('VerbDomains')->where(['VerbDomains.key !=' => 'cognitive', 'Verbs.rank IS NOT' => null])->count());
        $this->assertSame(0, $verbs->find()->contain('VerbDomains')->where(['VerbDomains.key' => 'psychomotor', 'Verbs.complexity IS' => null])->count());

        $this->assertSame([], (new Seeder())->run());
        $this->assertSame($count, $verbs->find()->count());
    }

    public function testLearningStrategiesHaveMethods(): void
    {
        $strategies = $this->fetchTable('Lookups')->find('tree', list: 'learning_strategy')->all();
        $this->assertCount(4, $strategies);
        foreach ($strategies as $strategy) {
            $this->assertNotEmpty($strategy->get('child_lookups'));
        }
    }
}
