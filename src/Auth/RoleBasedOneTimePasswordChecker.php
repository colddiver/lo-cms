<?php
declare(strict_types=1);

namespace App\Auth;

use Cake\Core\Configure;
use CakeDC\Auth\Authentication\OneTimePasswordAuthenticationCheckerInterface;

/**
 * TOTP is required for superusers, administrators and publishers, and for
 * anyone who has already set it up. Other users may opt in from their profile.
 */
class RoleBasedOneTimePasswordChecker implements OneTimePasswordAuthenticationCheckerInterface
{
    /**
     * Roles that must use two-factor authentication.
     *
     * @var list<string>
     */
    public const REQUIRED_ROLES = ['admin', 'publisher'];

    /**
     * @inheritDoc
     */
    public function isEnabled(): bool
    {
        return Configure::read('OneTimePasswordAuthenticator.login') !== false;
    }

    /**
     * @inheritDoc
     */
    public function isRequired(?array $user = null): bool
    {
        if (empty($user) || !$this->isEnabled()) {
            return false;
        }

        return !empty($user['is_superuser'])
            || in_array($user['role'] ?? null, self::REQUIRED_ROLES, true)
            || !empty($user['secret_verified']);
    }
}
