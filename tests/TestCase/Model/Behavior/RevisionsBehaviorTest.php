<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Behavior;

use App\Test\TestCase\SeededTestCase;
use Cake\I18n\I18n;
use Cake\ORM\Table;

/**
 * The revisions framework, exercised on the performance environments table
 * (versioned document types arrive in later phases).
 */
class RevisionsBehaviorTest extends SeededTestCase
{
    /**
     * @return \Cake\ORM\Table
     */
    protected function table(): Table
    {
        $table = $this->fetchTable('PerformanceEnvironments');
        $table->addBehavior('Revisions');

        return $table;
    }

    public function testEverySaveWritesARevisionWithTranslations(): void
    {
        $table = $this->table();
        $env = $table->newEntity(['code' => 'V', 'name' => 'Virtual', '_translations' => ['fr_CA' => ['name' => 'Virtuel']]]);
        $table->saveOrFail($env, ['revisionComment' => 'First']);
        $table->saveOrFail($table->patchEntity($env, ['name' => 'Virtual reality']), ['aiRunId' => 7]);

        $revisions = $table->getBehavior('Revisions')->findRevisions($env->id)->all()->toList();
        $this->assertCount(2, $revisions);
        $this->assertSame(2, $revisions[0]->number);
        $this->assertTrue($revisions[0]->isAiAssisted());
        $this->assertSame('First', $revisions[1]->comment);
        $data = $revisions[1]->data();
        $this->assertSame('Virtual', $data['name']);
        $this->assertSame('Virtuel', $data['_translations']['fr_CA']['name']);
    }

    public function testCompareAndRestore(): void
    {
        $table = $this->table();
        $env = $table->newEntity(['code' => 'V', 'name' => 'Virtual', '_translations' => ['fr_CA' => ['name' => 'Virtuel']]]);
        $table->saveOrFail($env);
        $env = $table->find('translations')->where(['PerformanceEnvironments.id' => $env->id])->firstOrFail();
        $table->saveOrFail($table->patchEntity($env, [
            'name' => 'Remote',
            '_translations' => ['fr_CA' => ['name' => 'À distance']],
        ]));

        $diff = $table->getBehavior('Revisions')->compareRevisions($env->id, 1, 2);
        $this->assertTrue($diff['name']['changed']);
        $this->assertSame(['from' => 'Virtual', 'to' => 'Remote', 'changed' => true], $diff['name']);
        $this->assertFalse($diff['code']['changed']);

        $table->getBehavior('Revisions')->restoreRevision($env->id, 1);
        $this->assertSame('Virtual', $table->get($env->id)->get('name'));
        I18n::setLocale('fr_CA');
        $this->assertSame('Virtuel', $table->get($env->id)->get('name'));

        $latest = $table->getBehavior('Revisions')->findRevisions($env->id)->firstOrFail();
        $this->assertSame(3, $latest->number);
        $this->assertSame(1, $latest->restored_from);
    }

    public function testDraftLeavesPublishedRecordUntouched(): void
    {
        $table = $this->table();
        $env = $table->newEntity(['code' => 'V', 'name' => 'Virtual']);
        $table->saveOrFail($env);
        $table->patchEntity($env, ['name' => 'Virtual (draft)']);
        $draft = $table->getBehavior('Revisions')->saveDraft($env, 'Work in progress');

        $this->assertSame('draft', $draft->status);
        $this->assertSame('Virtual', $table->get($env->id)->get('name'));
        $this->assertSame('Virtual (draft)', $table->getBehavior('Revisions')->latestDraft($env->id)?->data()['name']);

        $table->saveOrFail($table->patchEntity($table->get($env->id), ['name' => 'Virtual 2']));
        $this->assertNull($table->getBehavior('Revisions')->latestDraft($env->id));
    }
}
