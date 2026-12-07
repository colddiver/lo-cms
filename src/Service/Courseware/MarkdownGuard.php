<?php
declare(strict_types=1);

namespace App\Service\Courseware;

use App\Service\Content\Markdown;

/**
 * What a model must keep when it rewrites or translates Markdown: links to attachments, link
 * targets, placeholders, and the structure (headings, list items, table rows, code blocks). Code
 * checks these; an answer that breaks one is refused rather than handed to the author.
 */
final class MarkdownGuard
{
    /**
     * The first thing the rewritten text lost or changed, or null when it kept everything.
     *
     * @param string $source Text given to the model
     * @param string $result Text it returned
     * @return string|null
     */
    public static function problem(string $source, string $result): ?string
    {
        if (self::sorted(Markdown::attachmentNames($source)) !== self::sorted(Markdown::attachmentNames($result))) {
            return 'attachment links changed';
        }
        if (self::sorted(self::targets($source)) !== self::sorted(self::targets($result))) {
            return 'link targets changed';
        }
        if (self::sorted(self::placeholders($source)) !== self::sorted(self::placeholders($result))) {
            return 'placeholders changed';
        }
        foreach (self::STRUCTURE as $name => $pattern) {
            if (preg_match_all($pattern, $source) !== preg_match_all($pattern, $result)) {
                return "{$name} changed";
            }
        }

        return null;
    }

    /**
     * New text a model wrote may only point to attachments that exist.
     *
     * @param string $text Text
     * @param list<string> $available Attachment names
     * @return string|null
     */
    public static function unknownAttachment(string $text, array $available): ?string
    {
        $unknown = array_diff(Markdown::attachmentNames($text), $available);

        return $unknown ? 'an attachment that does not exist: ' . implode(', ', $unknown) : null;
    }

    private const STRUCTURE = [
        'headings' => '/^\s{0,3}#{1,6}\s/m',
        'list items' => '/^\s*(?:[-*+]|\d+[.)])\s/m',
        'table rows' => '/^\s*\|.*\|\s*$/m',
        'code blocks' => '/^\s*(?:```|~~~)/m',
    ];

    /**
     * @param string $text Markdown
     * @return list<string>
     */
    private static function targets(string $text): array
    {
        preg_match_all('/\]\(\s*<?([^)>\s]+)/u', $text, $m);

        return $m[1];
    }

    /**
     * @param string $text Text
     * @return list<string>
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\d+\}/', $text, $m);

        return $m[0];
    }

    /**
     * @param list<string> $values Values
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
