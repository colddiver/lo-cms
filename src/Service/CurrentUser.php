<?php
declare(strict_types=1);

namespace App\Service;

/**
 * The user the current request (or command) acts for, so the model layer can
 * stamp created_by / modified_by and write the audit log without reaching
 * into the request.
 */
final class CurrentUser
{
    private static ?string $id = null;

    /**
     * @param string|null $id User id, or null for anonymous / system
     * @return void
     */
    public static function set(?string $id): void
    {
        self::$id = $id;
    }

    /**
     * @return string|null
     */
    public static function id(): ?string
    {
        return self::$id;
    }

    /**
     * Run a callback acting as another user, restoring the previous one.
     *
     * @template T
     * @param string|null $id User id
     * @param callable(): T $callback Callback
     * @return T
     */
    public static function actAs(?string $id, callable $callback): mixed
    {
        $previous = self::$id;
        self::$id = $id;
        try {
            return $callback();
        } finally {
            self::$id = $previous;
        }
    }
}
