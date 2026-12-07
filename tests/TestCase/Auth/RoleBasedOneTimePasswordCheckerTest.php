<?php
declare(strict_types=1);

namespace App\Test\TestCase\Auth;

use App\Auth\RoleBasedOneTimePasswordChecker;
use Cake\TestSuite\TestCase;

class RoleBasedOneTimePasswordCheckerTest extends TestCase
{
    public function testRequiredForAdminsPublishersAndOptIns(): void
    {
        $checker = new RoleBasedOneTimePasswordChecker();
        $this->assertTrue($checker->isEnabled());
        $this->assertFalse($checker->isRequired(null));
        $this->assertTrue($checker->isRequired(['role' => 'admin']));
        $this->assertTrue($checker->isRequired(['role' => 'publisher']));
        $this->assertTrue($checker->isRequired(['role' => 'reader', 'is_superuser' => true]));
        $this->assertFalse($checker->isRequired(['role' => 'instructor']));
        $this->assertTrue($checker->isRequired(['role' => 'instructor', 'secret_verified' => true]));
    }
}
