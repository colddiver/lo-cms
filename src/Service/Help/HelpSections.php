<?php
declare(strict_types=1);

namespace App\Service\Help;

/**
 * The manual's section names, translated where they are shown.
 *
 * The manifest writes them as plain English data: it is loaded once per process and cached, so a
 * `__()` inside it would serve the first request's language to everybody. The list below exists so
 * `bin/cake i18n extract` puts every section in the catalogue; `bin/cake help_audit` fails on a
 * manifest section missing from it.
 */
final class HelpSections
{
    /**
     * A section name in the reader's language.
     *
     * @param string $name Section name as the manifest writes it
     * @return string
     */
    public static function label(string $name): string
    {
        return self::labels()[$name] ?? __($name);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'Start here' => __('Start here'),
            'Using lo-cms' => __('Using lo-cms'),
            'Competencies' => __('Competencies'),
            'Courseware' => __('Courseware'),
            'Courses' => __('Courses'),
            'Curricula' => __('Curricula'),
            'Publications' => __('Publications'),
            'Administration' => __('Administration'),
            'Other' => __('Other'),
        ];
    }
}
