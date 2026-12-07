<?php
declare(strict_types=1);

namespace App\Model\Entity;

use CakeDC\Users\Model\Entity\User as BaseUser;

/**
 * @property string $id
 * @property string $username
 * @property string|null $email
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $role
 * @property bool $is_superuser
 * @property bool $active
 * @property string|null $locale
 * @property string|null $timezone
 * @property array<\App\Model\Entity\UnitMembership> $unit_memberships
 */
class User extends BaseUser
{
    /**
     * Name to show in lists and logs.
     *
     * @return string
     */
    protected function _getDisplayName(): string
    {
        $name = trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));

        return $name !== '' ? $name : (string)$this->username;
    }
}
