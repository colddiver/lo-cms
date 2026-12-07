<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * Code checks for what a model can't be trusted to keep: placeholders,
 * links to other records, Markdown structure, attachment names. Each
 * returns null when the answer is fine, or the problem.
 */
final class Guards
{
    /**
     * `{0}`, `{name}`, `%s` placeholders must survive unchanged.
     *
     * @param string $source Source text
     * @param string $answer Model answer
     * @return string|null
     */
    public static function placeholders(string $source, string $answer): ?string
    {
        $find = fn(string $t) => preg_match_all('/\{[A-Za-z0-9_]+\}|%[sd]/', $t, $m) ? array_count_values($m[0]) : [];
        $a = $find($source);
        $b = $find($answer);
        ksort($a);
        ksort($b);

        return $a === $b ? null : 'placeholders changed';
    }

    /**
     * Markdown link targets and images (record links, attachments) must be kept.
     *
     * @param string $source Source text
     * @param string $answer Model answer
     * @return string|null
     */
    public static function links(string $source, string $answer): ?string
    {
        $find = function (string $t): array {
            preg_match_all('/\]\(([^)\s]+)[^)]*\)/', $t, $m);
            $targets = $m[1];
            sort($targets);

            return $targets;
        };

        return $find($source) === $find($answer) ? null : 'links or attachments changed';
    }

    /**
     * Same number of headings, list items and code fences.
     *
     * @param string $source Source text
     * @param string $answer Model answer
     * @return string|null
     */
    public static function markdownStructure(string $source, string $answer): ?string
    {
        $shape = fn(string $t) => [
            preg_match_all('/^#{1,6} /m', $t),
            preg_match_all('/^\s*(?:[-*+]|\d+\.) /m', $t),
            preg_match_all('/^```/m', $t),
        ];

        return $shape($source) === $shape($answer) ? null : 'Markdown structure changed';
    }

    /**
     * All of the above.
     *
     * @param string $source Source text
     * @param string $answer Model answer
     * @return string|null
     */
    public static function translation(string $source, string $answer): ?string
    {
        return self::placeholders($source, $answer) ?? self::links($source, $answer) ?? self::markdownStructure($source, $answer);
    }
}
