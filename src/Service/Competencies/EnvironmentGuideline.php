<?php
declare(strict_types=1);

namespace App\Service\Competencies;

/**
 * The guideline that matches a verb's domain to the environments it is usually demonstrated in:
 * cognitive verbs at X and A, psychomotor verbs at S, O and P, affective verbs anywhere.
 *
 * A **warning**, never a rule: a table may have good reasons to differ. It applies to the default
 * environment codes; an organization that replaces them gets no warnings for codes it invented.
 */
final class EnvironmentGuideline
{
    /**
     * Codes each domain is usually demonstrated at. N (not applicable) never warns.
     *
     * @var array<string, list<string>>
     */
    public const EXPECTED = [
        'cognitive' => ['X', 'A'],
        'psychomotor' => ['S', 'O', 'P'],
    ];

    /**
     * Codes the guideline knows; others never warn.
     *
     * @var list<string>
     */
    public const KNOWN = ['X', 'A', 'S', 'O', 'P'];

    /**
     * A warning for a verb domain at an environment, or null when it fits.
     *
     * @param string|null $domain Verb domain key (cognitive, affective, psychomotor), null for a node without a verb
     * @param string|null $code Environment code
     * @return string|null
     */
    public static function check(?string $domain, ?string $code): ?string
    {
        $expected = self::EXPECTED[(string)$domain] ?? null;
        if ($expected === null || !in_array($code, self::KNOWN, true) || in_array($code, $expected, true)) {
            return null;
        }

        return $domain === 'cognitive'
            ? __('A cognitive verb is usually demonstrated at X or A.')
            : __('A psychomotor verb is usually demonstrated at S, O or P.');
    }

    /**
     * The guideline's expectations, for the table editor's script: domain => codes.
     *
     * @return array<string, array{codes: list<string>, message: string}>
     */
    public static function forScript(): array
    {
        return [
            'cognitive' => ['codes' => self::EXPECTED['cognitive'], 'message' => (string)self::check('cognitive', 'S')],
            'psychomotor' => ['codes' => self::EXPECTED['psychomotor'], 'message' => (string)self::check('psychomotor', 'A')],
            'known' => ['codes' => self::KNOWN, 'message' => ''],
        ];
    }
}
