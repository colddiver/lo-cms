<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\I18n\Locales;
use App\Service\CurrentUser;
use App\Service\Seeder;
use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;
use Migrations\TestSuite\Migrator;

/**
 * Test case with the seeded reference data (languages, taxonomy, lookups).
 * Every table is emptied and the seed data loaded again before each test.
 */
abstract class SeededTestCase extends TestCase
{
    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        (new Migrator())->truncate('test');
        $this->getTableLocator()->clear();
        Locales::reset();
        (new Seeder())->run();
        I18n::setLocale('en_CA');
        CurrentUser::set(null);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        I18n::setLocale('en_CA');
        CurrentUser::set(null);
        Locales::reset();
        parent::tearDown();
    }
}
