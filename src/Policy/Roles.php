<?php
declare(strict_types=1);

namespace App\Policy;

/**
 * Global roles (CakeDC/Users' `role` field) and unit roles (unit_memberships.role).
 */
final class Roles
{
    public const READER = 'reader';
    public const INSTRUCTOR = 'instructor';
    public const COMPETENCY_MANAGER = 'competency_manager';
    public const PUBLISHER = 'publisher';
    public const ADMIN = 'admin';

    public const UNIT_INSTRUCTOR = 'instructor';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::READER, self::INSTRUCTOR, self::COMPETENCY_MANAGER, self::PUBLISHER, self::ADMIN];
    }

    /**
     * Role names in the current locale, for forms and lists.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::READER => __('Reader'),
            self::INSTRUCTOR => __('Instructor'),
            self::COMPETENCY_MANAGER => __('Competency manager'),
            self::PUBLISHER => __('Publisher'),
            self::ADMIN => __('Administrator'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function unitOptions(): array
    {
        return [self::UNIT_INSTRUCTOR => __('Instructor')];
    }
}
