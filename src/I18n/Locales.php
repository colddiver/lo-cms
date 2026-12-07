<?php
declare(strict_types=1);

namespace App\I18n;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * The active locales, from the `languages` table (cached), with a
 * configuration fallback while the database is not installed yet.
 */
final class Locales
{
    private const CACHE_KEY = 'locms_active_locales';

    /**
     * @var array{locales: array<string, string>, default: string}|null
     */
    private static ?array $memo = null;

    /**
     * Active locales => name in its own language, in display order.
     *
     * @return array<string, string>
     */
    public static function active(): array
    {
        return self::load()['locales'];
    }

    /**
     * @return string
     */
    public static function default(): string
    {
        return self::load()['default'];
    }

    /**
     * @param string|null $locale Locale
     * @return bool
     */
    public static function isActive(?string $locale): bool
    {
        return $locale !== null && isset(self::active()[$locale]);
    }

    /**
     * Find the active locale matching a requested one: exact, then by language.
     *
     * @param string|null $locale Requested locale (fr, fr-CA, fr_CA)
     * @return string|null
     */
    public static function match(?string $locale): ?string
    {
        if ($locale === null || $locale === '') {
            return null;
        }
        $locale = str_replace('-', '_', $locale);
        if (self::isActive($locale)) {
            return $locale;
        }
        $language = strtolower(explode('_', $locale)[0]);
        foreach (array_keys(self::active()) as $candidate) {
            if (strtolower(explode('_', $candidate)[0]) === $language) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Forget the cached list (after a language is saved).
     *
     * @return void
     */
    public static function clear(): void
    {
        self::$memo = null;
        Cache::delete(self::CACHE_KEY, '_cake_model_');
    }

    /**
     * @return array{locales: array<string, string>, default: string}
     */
    private static function load(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }
        $fallback = [
            'locales' => (array)Configure::read('LoCms.locales', ['en_CA' => 'English', 'fr_CA' => 'Français']),
            'default' => (string)Configure::read('App.defaultLocale', 'en_CA'),
        ];
        try {
            $cached = Cache::read(self::CACHE_KEY, '_cake_model_');
            if (is_array($cached)) {
                return self::$memo = $cached;
            }
            $rows = TableRegistry::getTableLocator()->get('Languages')->find()
                ->select(['locale', 'name', 'is_default'])
                ->where(['active' => true])
                ->orderBy(['sort_order' => 'ASC', 'locale' => 'ASC'])
                ->disableHydration()
                ->all();
            $locales = [];
            $default = null;
            foreach ($rows as $row) {
                $locales[$row['locale']] = $row['name'];
                if ($row['is_default']) {
                    $default = $row['locale'];
                }
            }
            if (!$locales) {
                return self::$memo = $fallback;
            }
            $result = ['locales' => $locales, 'default' => $default ?? array_key_first($locales)];
            Cache::write(self::CACHE_KEY, $result, '_cake_model_');

            return self::$memo = $result;
        } catch (Throwable) {
            // No database yet (first run, setup command): use configuration.
            return $fallback;
        }
    }

    /**
     * For tests: reset the in-memory copy.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$memo = null;
        try {
            Cache::delete(self::CACHE_KEY, '_cake_model_');
        } catch (Throwable) {
        }
    }
}
