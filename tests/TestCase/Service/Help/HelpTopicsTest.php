<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Help;

use App\Service\Help\HelpSearch;
use App\Service\Help\HelpTopics;
use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;

class HelpTopicsTest extends TestCase
{
    private HelpTopics $topics;

    protected function setUp(): void
    {
        parent::setUp();
        $this->topics = new HelpTopics(TESTS . 'Fixture' . DS . 'help' . DS);
    }

    protected function tearDown(): void
    {
        I18n::setLocale('en_CA');
        parent::tearDown();
    }

    public function testPlannedTopicsAreSkipped(): void
    {
        $this->assertSame(['good-topic', 'english-only'], array_keys($this->topics->all()));
        $this->assertNull($this->topics->find('planned-later'));
    }

    public function testAudiences(): void
    {
        $reader = ['role' => 'reader'];
        $instructor = ['role' => 'instructor'];
        $admin = ['role' => 'admin'];
        $superuser = ['role' => 'reader', 'is_superuser' => true];

        $this->assertTrue($this->topics->mayRead(null, 'everyone'));
        $this->assertFalse($this->topics->mayRead(null, 'instructor'));
        $this->assertFalse($this->topics->mayRead($reader, 'instructor'));
        $this->assertTrue($this->topics->mayRead($instructor, 'instructor'));
        $this->assertTrue($this->topics->mayRead($admin, 'competency_manager'));
        $this->assertFalse($this->topics->mayRead($admin, 'superuser'));
        $this->assertTrue($this->topics->mayRead($superuser, 'superuser'));
        // A typo hides the topic from everyone but superusers.
        $this->assertFalse($this->topics->mayRead($admin, 'admni'));
        $this->assertTrue($this->topics->mayRead($superuser, 'admni'));
    }

    public function testForReaderGroupsBySectionWithTitles(): void
    {
        $sections = $this->topics->forReader(['role' => 'reader'], 'fr');
        $this->assertSame(['Start here'], array_keys($sections));
        $this->assertSame('Une bonne rubrique', $sections['Start here'][0]['title']);
    }

    public function testLanguageFallbackAndTitle(): void
    {
        $this->assertSame('fr', $this->topics->languageFor('good-topic', 'fr'));
        $this->assertSame('en', $this->topics->languageFor('english-only', 'fr'));
        // No heading: the slug stands in.
        $this->assertSame('english-only', $this->topics->title('english-only', 'en'));
    }

    public function testRenderDropsTitleAndAddsAnchors(): void
    {
        $html = (string)$this->topics->render('good-topic', 'en')['html'];
        $this->assertStringNotContainsString('A good topic', $html);
        $this->assertStringContainsString('<h2 id="saving">Saving a record</h2>', $html);
        $this->assertStringContainsString('<h2 id="revisions-et-accents">', $html);
        $this->assertStringContainsString('<figure class="hf-figure">', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('<figcaption>The form</figcaption>', $html);
        $this->assertStringContainsString('Diagram missing: missing.svg', $html);
        $this->assertStringNotContainsString('Not a token', $html);
    }

    public function testFigureLabelsFollowTheReadersLanguage(): void
    {
        I18n::setLocale('fr_CA');
        $html = (string)$this->topics->render('good-topic', 'fr')['html'];
        $this->assertStringContainsString('>Enregistrer</text>', $html);
        $this->assertStringContainsString('Traduction : Aide', $html);
    }

    public function testScreenshotsAreImagesServedByTheHelp(): void
    {
        $html = (string)$this->topics->render('good-topic', 'en')['html'];
        $this->assertStringContainsString('<img class="hf-screenshot" src="/help/good-topic/figures/screen.en.png" width="2" height="1" loading="lazy" alt="The screen">', $html);
        $this->assertStringNotContainsString('<p><figure', $html);
    }

    public function testAnchorsAreTheSameInEveryLanguageWhenExplicit(): void
    {
        $this->assertContains('saving', $this->topics->anchors('good-topic', 'en'));
        $this->assertContains('saving', $this->topics->anchors('good-topic', 'fr'));
    }

    public function testTableClassAndAiMark(): void
    {
        $this->assertSame('<table class="table">', HelpTopics::withTableClass('<table>', 'table'));
        $this->assertSame('<table class="mine">', HelpTopics::withTableClass('<table class="mine">', 'table'));
        $this->assertSame('<h2>Drafting MARK</h2>', HelpTopics::withAiMark('<h2>Drafting :ai:</h2>', 'MARK'));
    }

    public function testSearchIgnoresCaseAndAccentsAndNeedsEveryWord(): void
    {
        $search = new HelpSearch($this->topics);
        $results = $search->search(['role' => 'reader'], 'en', 'revision EVALUATION');
        $this->assertCount(1, $results);
        $this->assertSame('good-topic', $results[0]['slug']);
        $this->assertSame('revisions-et-accents', $results[0]['sections'][0]['anchor']);
        $this->assertStringContainsString('<mark>Évaluation</mark>', $results[0]['sections'][0]['excerpt']);

        $this->assertSame([], $search->search(['role' => 'reader'], 'en', 'revision unicorn'));
        $this->assertSame([], $search->search(['role' => 'reader'], 'en', 'a'));
        // Topics the reader may not open are not searched.
        $this->assertSame([], $search->search(['role' => 'reader'], 'en', 'here'));
    }
}
