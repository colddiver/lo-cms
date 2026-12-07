<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Behavior;

use App\Service\CurrentUser;
use App\Test\TestCase\SeededTestCase;

class AuditBehaviorTest extends SeededTestCase
{
    public function testCreateUpdateDeleteAreLoggedWithUserAndChanges(): void
    {
        $userId = '00000000-0000-4000-8000-000000000001';
        CurrentUser::set($userId);
        $units = $this->fetchTable('Units');
        $logs = $this->fetchTable('AuditLogs');

        $unit = $units->newEntity(['key' => 'school', 'name' => 'School']);
        $units->saveOrFail($unit);
        $this->assertSame($userId, $unit->get('created_by'));

        $units->patchEntity($unit, ['name' => 'Fire school', '_translations' => ['fr_CA' => ['name' => 'École']]]);
        $units->saveOrFail($unit);
        $units->deleteOrFail($unit);

        $entries = $logs->find()->where(['source' => 'Units', 'foreign_key' => (string)$unit->id])->orderBy(['id' => 'ASC'])->all()->toList();
        $this->assertSame(['create', 'update', 'delete'], array_map(fn($e) => $e->get('action'), $entries));
        $this->assertSame($userId, $entries[1]->get('user_id'));
        $changes = json_decode($entries[1]->get('changes'), true);
        $this->assertSame(['before' => 'School', 'after' => 'Fire school'], $changes['name']);
        $this->assertSame(['before' => null, 'after' => 'École'], $changes['name@fr_CA']);
    }

    public function testSecretsAreMasked(): void
    {
        $users = $this->fetchTable('Users');
        $user = $users->newEntity(['username' => 'jo', 'email' => 'jo@example.org', 'password' => 'a-long-password'], ['validate' => false]);
        $users->saveOrFail($user);
        $log = $this->fetchTable('AuditLogs')->find()->where(['source' => 'Users'])->firstOrFail();
        $changes = json_decode($log->get('changes'), true);
        $this->assertSame('***', $changes['password']['after']);
    }

    public function testUnchangedSaveIsNotLogged(): void
    {
        $units = $this->fetchTable('Units');
        $unit = $units->find()->firstOrFail();
        $before = $this->fetchTable('AuditLogs')->find()->count();
        $units->saveOrFail($units->patchEntity($unit, ['name' => $unit->get('name')]));
        $this->assertSame($before, $this->fetchTable('AuditLogs')->find()->count());
    }
}
