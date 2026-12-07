<?php
declare(strict_types=1);

namespace App\I18n;

use Cake\I18n\Number;

/**
 * Durations stored in minutes, shown as hours and minutes in the current locale.
 */
final class Duration
{
    /**
     * @param int $minutes Minutes
     * @return string
     */
    public static function format(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        if ($hours === 0) {
            return __n('{0} minute', '{0} minutes', $rest, Number::format($rest));
        }
        if ($rest === 0) {
            return __n('{0} hour', '{0} hours', $hours, Number::format($hours));
        }

        return __('{0} h {1} min', Number::format($hours), Number::format($rest));
    }
}
