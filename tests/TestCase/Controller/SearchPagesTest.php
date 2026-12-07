<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\IntegrationCase;
use Cake\Core\Configure;

class SearchPagesTest extends IntegrationCase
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
        $user = $this->signIn('instructor', ['username' => 'instructor', 'email' => 'instructor@example.org', 'first_name' => 'Ada', 'last_name' => 'Warden']);
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $this->unit, 'role' => 'instructor']));
    }

    private function competency(string $key): int
    {
        return (int)$this->fetchTable('Competencies')->find()->where(['key' => $key])->firstOrFail()->get('id');
    }

    /**
     * @return list<string> Titles of the results, in order
     */
    private function results(): array
    {
        preg_match_all('#<span class="fw-semibold">\s*(?:<span class="font-monospace[^>]*>[^<]*</span>)?(.*?)\s*</span>#s', (string)$this->_response->getBody(), $titles);

        return array_map(fn($t) => trim(html_entity_decode(strip_tags($t), ENT_QUOTES)), $titles[1]);
    }

    public function testWordsAreFoundInTextAndInEveryLanguage(): void
    {
        $this->signIn('reader');
        $this->get('/search?q=deep+fryer');
        $this->assertResponseOk();
        // The chart's table and the first learning object's workbook question; activities and exams are not for readers.
        $this->assertSame(['The classes of fire', 'Fire classes chart'], $this->results());

        $this->get('/search?q=friteuse');
        $this->assertSame(['The classes of fire', 'Fire classes chart'], $this->results());

        $this->get('/search?q=FFW-101');
        $this->assertSame(['Floor Fire Warden'], $this->results());
    }

    public function testFacetsNarrowTheResultsAndCountWhatIsLeft(): void
    {
        $this->instructor();
        $this->get('/search?all=1');
        $this->assertResponseOk();
        $this->assertResponseContains('14 documents');
        $this->assertResponseContains('data-facet="strategy"');

        // An area: everything under it, through the learning objects of activities and courses.
        $extinguisher = $this->competency('use-extinguisher');
        $this->get('/search?all=1&specific[]=' . $extinguisher);
        // The curriculum through its competency table, external training through what it gives.
        $this->assertSame([
            'Floor fire warden qualification',
            'Floor Fire Warden',
            'Reading an extinguisher label',
            'The classes of fire',
            'The PASS technique',
            'Extinguisher briefing',
            'Fire classes chart',
            'Extinguishers: written test',
            'Live-fire extinguisher practice',
        ], $this->results());

        // A strategy: the activity using it, the learning objects it teaches and the course holding it.
        $simulation = (int)$this->fetchTable('Lookups')->find()->where(['key' => 'simulation'])->firstOrFail()->get('id');
        $this->get('/search?all=1&strategy[]=' . $simulation);
        $this->assertSame(['Floor Fire Warden', 'The evacuation routes of your floor', 'When the fire alarm sounds', 'Evacuation walk-through'], $this->results());

        // Two facets together; the type facet still counts each type within the strategy.
        $this->get('/search?all=1&strategy[]=' . $simulation . '&type[]=LearningObjects');
        $this->assertSame(['The evacuation routes of your floor', 'When the fire alarm sounds'], $this->results());
        $this->assertMatchesRegularExpression('#Learning activities</span>\s*<span class="badge[^"]*">1</span>#', (string)$this->_response->getBody());
    }

    public function testReadersDoNotFindActivitiesOrExams(): void
    {
        $this->signIn('reader');
        $this->get('/search?all=1');
        $this->assertResponseContains('11 documents');
        $this->assertResponseNotContains('Extinguisher briefing');
        $this->assertResponseNotContains('Extinguishers: written test');
    }

    public function testGuestsSearchOnlyWithGuestAccess(): void
    {
        $this->get('/search?q=fire');
        $this->assertRedirectContains('/login');
        Configure::write('LoCms.guestAccess', true);
        $this->get('/search?q=fire');
        $this->assertResponseOk();
        $this->assertResponseContains('The classes of fire');
    }

    public function testUnitHomeShowsCountsRecentDocumentsAndAuthors(): void
    {
        $this->instructor();
        $this->get('/units/training');
        $this->assertResponseOk();
        $this->assertResponseContains('id="unit-counts"');
        $this->assertMatchesRegularExpression('#>5</div>\s*<div class="text-body-secondary">Learning objects#', (string)$this->_response->getBody());
        $this->assertMatchesRegularExpression('#>1</div>\s*<div class="text-body-secondary">Exams#', (string)$this->_response->getBody());
        $this->assertResponseContains('Ada Warden');
        $this->assertResponseContains('FFW-101');

        $this->get('/units/no-such-unit');
        $this->assertResponseCode(404);

        $this->get('/');
        $this->assertResponseContains('/units/training');
        $this->assertResponseContains('Recently modified');
    }

    public function testReadersSeeOnlyOpenTypesOnAUnitHome(): void
    {
        $this->signIn('reader');
        $this->get('/units/training');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Learning activities</div>');
        $this->assertResponseContains('Courses</div>');
    }
}
