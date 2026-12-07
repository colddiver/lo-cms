<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\CompetenciesTable;
use App\Test\TestCase\SeededTestCase;
use Cake\I18n\I18n;

class CompetenciesTableTest extends SeededTestCase
{
    private CompetenciesTable $table;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \App\Model\Table\CompetenciesTable $table */
        $table = $this->fetchTable('Competencies');
        $this->table = $table;
    }

    private function verb(string $key): int
    {
        return (int)$this->fetchTable('Verbs')->find()->where(['key' => $key])->firstOrFail()->get('id');
    }

    /**
     * @return array<string, \App\Model\Entity\Competency>
     */
    private function branch(): array
    {
        $area = $this->table->saveOrFail($this->table->newEntity(['level' => 'area', 'label' => 'Workplace safety']));
        $general = $this->table->saveOrFail($this->table->newEntity(['level' => 'general', 'parent_id' => $area->id, 'label' => 'Respond to fire emergencies']));
        $specific = $this->table->saveOrFail($this->table->newEntity(['level' => 'specific', 'parent_id' => $general->id, 'label' => 'Use a portable fire extinguisher']));
        $sub = $this->table->saveOrFail($this->table->newEntity([
            'level' => 'sub', 'parent_id' => $specific->id, 'verb_id' => $this->verb('c-list'), 'body' => 'the classes of fire',
            '_translations' => ['fr_CA' => ['body' => 'les classes de feux']],
        ]));

        return compact('area', 'general', 'specific', 'sub');
    }

    public function testLevelsMustNest(): void
    {
        $nodes = $this->branch();
        $wrong = $this->table->newEntity(['level' => 'sub', 'parent_id' => $nodes['area']->id, 'verb_id' => $this->verb('c-list'), 'body' => 'x']);
        $this->assertFalse($this->table->save($wrong));
        $this->assertArrayHasKey('parent_id', $wrong->getErrors());

        $orphan = $this->table->newEntity(['level' => 'general', 'label' => 'No area']);
        $this->assertFalse($this->table->save($orphan));

        $underSub = $this->table->newEntity(['level' => 'area', 'parent_id' => $nodes['sub']->id, 'label' => 'x']);
        $this->assertFalse($this->table->save($underSub));
    }

    public function testRequiredFieldsDependOnLevel(): void
    {
        $sub = $this->table->newEntity(['level' => 'sub', 'label' => 'Not a sub-competency text']);
        $this->assertArrayHasKey('verb_id', $sub->getErrors());
        $this->assertArrayHasKey('body', $sub->getErrors());
        $area = $this->table->newEntity(['level' => 'area']);
        $this->assertArrayHasKey('label', $area->getErrors());
    }

    public function testKeysAreGeneratedAndUnique(): void
    {
        $a = $this->table->saveOrFail($this->table->newEntity(['level' => 'area', 'label' => 'Sécurité au travail']));
        $b = $this->table->saveOrFail($this->table->newEntity(['level' => 'area', 'label' => 'Sécurité au travail']));
        $this->assertSame('securite-au-travail', $a->key);
        $this->assertSame('securite-au-travail-2', $b->key);
    }

    public function testTextIsVerbAndBodyInTheReadersLanguage(): void
    {
        $nodes = $this->branch();
        $sub = $this->table->get($nodes['sub']->id, contain: ['Verbs']);
        $this->assertSame('List the classes of fire', $sub->text);
        I18n::setLocale('fr_CA');
        $this->getTableLocator()->clear();
        $sub = $this->fetchTable('Competencies')->get($nodes['sub']->id, contain: ['Verbs']);
        $this->assertSame('Énumérer les classes de feux', $sub->text);
        $area = $this->fetchTable('Competencies')->get($nodes['area']->id);
        $this->assertTrue($area->get('_untranslated'));
    }

    public function testEverySaveIsARevisionWithoutTreeColumns(): void
    {
        $nodes = $this->branch();
        $sub = $this->table->get($nodes['sub']->id);
        $sub->set('body', 'the four classes of fire');
        $this->table->saveOrFail($sub, ['revisionComment' => 'Clearer']);
        /** @var \App\Model\Behavior\RevisionsBehavior $revisions */
        $revisions = $this->table->getBehavior('Revisions');
        $this->assertSame(2, $revisions->findRevisions($sub->id)->count());
        $latest = $revisions->findRevisions($sub->id)->firstOrFail();
        $this->assertSame('Clearer', $latest->get('comment'));
        $this->assertArrayNotHasKey('lft', $latest->data());
        $this->assertSame('les classes de feux', $latest->data()['_translations']['fr_CA']['body']);
    }

    public function testUsedNodesCannotBeDeleted(): void
    {
        $nodes = $this->branch();
        $this->assertTrue($this->table->inUse($nodes['specific']));
        $this->assertFalse($this->table->delete($nodes['specific']));
        $this->assertFalse($this->table->inUse($nodes['sub']));
        $this->assertTrue($this->table->delete($nodes['sub']));
    }

    public function testSimilarFindsCloseBodiesInAnyLanguage(): void
    {
        $nodes = $this->branch();
        $hits = $this->table->similar('The classes of fires');
        $this->assertCount(1, $hits);
        $this->assertSame($nodes['sub']->id, $hits[0]['competency']->id);
        $this->assertCount(1, $this->table->similar('classes de feux'));
        $this->assertSame([], $this->table->similar('the classes of fire', $nodes['sub']->id));
        $this->assertSame([], $this->table->similar('operate a pump'));
    }

    public function testAncestors(): void
    {
        $nodes = $this->branch();
        $path = $this->table->ancestors($nodes['sub']->id);
        $this->assertSame(['Workplace safety', 'Respond to fire emergencies', 'Use a portable fire extinguisher'], array_map(fn($n) => $n->text, $path));
    }
}
