<?php
declare(strict_types=1);

namespace App\Test\TestCase\Policy;

use App\Policy\AccessPolicy;
use App\Test\TestCase\SeededTestCase;

class AccessPolicyTest extends SeededTestCase
{
    public function testUnitInstructorRights(): void
    {
        $users = $this->fetchTable('Users');
        $user = $users->newEntity(['username' => 'ana', 'email' => 'ana@example.org', 'password' => 'x'], ['validate' => false]);
        $user->set('role', 'instructor');
        $users->saveOrFail($user);
        $unit = $this->fetchTable('Units')->find()->firstOrFail();
        $other = $this->fetchTable('Units')->saveOrFail($this->fetchTable('Units')->newEntity(['key' => 'other', 'name' => 'Other']));
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $unit->id, 'role' => 'instructor']));

        $policy = new AccessPolicy();
        $data = $user->toArray();
        $this->assertTrue($policy->canEditCourseware($data, [$unit->id]));
        $this->assertFalse($policy->canEditCourseware($data, [$other->id]));
        $this->assertTrue($policy->canReadPublication($data, 'instructor', 'official', [$unit->id, $other->id]));
        $this->assertFalse($policy->canReadPublication($data, 'workbook', 'official', [$other->id]));
        $this->assertTrue($policy->canReadPublication($data, 'reference', 'official', [$other->id]));
        $this->assertFalse($policy->canReadPublication(null, 'reference', 'official', []));
        // Drafts: whoever may generate them, for this course.
        $this->assertTrue($policy->canReadPublication($data, 'reference', 'draft', [$unit->id]));
        $this->assertFalse($policy->canReadPublication($data, 'reference', 'draft', [$other->id]));
        $this->assertTrue($policy->canGeneratePublication($data, 'draft', [$unit->id]));
        $this->assertFalse($policy->canGeneratePublication($data, 'official', [$unit->id]));
        $this->assertTrue($policy->canGeneratePublication(['role' => 'publisher'], 'official', []));
        $this->assertTrue($policy->canReadPublication(['role' => 'publisher'], 'workbook', 'official', [$other->id]));
        $this->assertFalse($policy->canPublishOfficial($data));
        $this->assertTrue($policy->canPublishOfficial(['role' => 'admin']));
        $this->assertTrue($policy->canManageCompetencies(['role' => 'competency_manager']));
    }
}
