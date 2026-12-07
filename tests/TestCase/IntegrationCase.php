<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Model\Entity\User;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * Integration tests: seeded database, helpers to sign in as a role.
 * Signed-in sessions skip the TOTP step, as CakeDC's session authenticator does.
 */
abstract class IntegrationCase extends SeededTestCase
{
    use IntegrationTestTrait;

    /**
     * Create a user and put them in the session.
     *
     * @param string $role Global role
     * @param array<string, mixed> $extra Extra fields
     * @return \App\Model\Entity\User
     */
    protected function signIn(string $role = 'reader', array $extra = []): User
    {
        $users = $this->fetchTable('Users');
        /** @var \App\Model\Entity\User $user */
        $user = $users->newEntity($extra + [
            'username' => $role . '-user',
            'email' => $role . '@example.org',
            'password' => 'a-long-test-password',
            'active' => true,
        ], ['accessibleFields' => ['*' => true], 'validate' => false]);
        $user->set('role', $role);
        $users->saveOrFail($user);
        $this->session(['Auth' => $users->get($user->id)]);

        return $user;
    }

    /**
     * Send CSRF and form-protection tokens with POSTs.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }
}
