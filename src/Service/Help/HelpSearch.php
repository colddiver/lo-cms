<?php
declare(strict_types=1);

namespace App\Service\Help;

use Normalizer;

/**
 * Search over the topics a reader may open, in their language. No index: the manual is small, and
 * reading a few dozen files per search costs less than keeping an index in step with them.
 *
 * A topic matches when it holds every word (case and accents ignored, matched at the start of a
 * word so "revision" finds "revisions"). Title hits weigh most, then section headings, then text.
 */
class HelpSearch
{
    public const MIN_WORD = 2;
    public const SECTIONS_PER_TOPIC = 3;
    private const EXCERPT_RADIUS = 110;

    /**
     * @param \App\Service\Help\HelpTopics $topics Topics
     */
    public function __construct(private readonly HelpTopics $topics)
    {
    }

    /**
     * The words searched for, as typed.
     *
     * @param string $query Query
     * @return list<string>
     */
    public static function words(string $query): array
    {
        $out = [];
        foreach (preg_split('/[\s,;:!?"«»“”()]+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $word = trim($word, ".'’-");
            if (mb_strlen($word) >= self::MIN_WORD && !in_array($word, $out, true)) {
                $out[] = $word;
            }
        }

        return $out;
    }

    /**
     * Topics holding every word, best first.
     *
     * @param array<string, mixed>|null $user Reader
     * @param string $language Language
     * @param string $query Query
     * @return list<array{slug: string, title: string, score: int, sections: list<array{heading: string|null, anchor: string|null, excerpt: string}>}>
     */
    public function search(?array $user, string $language, string $query): array
    {
        $words = array_map(self::fold(...), self::words($query));
        if (!$words) {
            return [];
        }
        $results = [];
        foreach ($this->topics->forReader($user, $language) as $entries) {
            foreach ($entries as $entry) {
                $slug = (string)$entry['slug'];
                $resolved = $this->topics->languageFor($slug, $language);
                $markdown = $resolved === null ? null : $this->topics->markdown($slug, $resolved);
                $result = $markdown === null ? null : $this->match($slug, (string)$entry['title'], $markdown, $words);
                if ($result !== null) {
                    $results[] = $result;
                }
            }
        }
        usort($results, fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        return $results;
    }

    /**
     * @param string $slug Slug
     * @param string $title Title
     * @param string $markdown Markdown
     * @param list<string> $words Folded words
     * @return array{slug: string, title: string, score: int, sections: list<array{heading: string|null, anchor: string|null, excerpt: string}>}|null
     */
    private function match(string $slug, string $title, string $markdown, array $words): ?array
    {
        $sections = self::sections($markdown);
        $foldedTitle = self::fold($title);
        $score = 0;
        foreach ($words as $word) {
            $found = self::count($foldedTitle, $word) > 0;
            foreach ($sections as $section) {
                if ($found) {
                    break;
                }
                $found = self::count(self::fold(($section['heading'] ?? '') . ' ' . $section['text']), $word) > 0;
            }
            if (!$found) {
                return null;
            }
            $score += self::count($foldedTitle, $word) > 0 ? 20 : 0;
        }

        $scored = [];
        foreach ($sections as $i => $section) {
            $heading = self::fold((string)$section['heading']);
            $text = self::fold($section['text']);
            $points = 0;
            foreach ($words as $word) {
                $points += 6 * min(1, self::count($heading, $word)) + min(5, self::count($text, $word));
            }
            if ($points > 0) {
                $scored[] = ['points' => $points, 'order' => $i, 'section' => $section];
            }
        }
        $score += array_sum(array_column($scored, 'points'));
        usort($scored, fn(array $a, array $b): int => [$b['points'], $a['order']] <=> [$a['points'], $b['order']]);

        $listed = [];
        foreach (array_slice($scored, 0, self::SECTIONS_PER_TOPIC) as $hit) {
            $listed[] = [
                'heading' => $hit['section']['heading'],
                'anchor' => $hit['section']['anchor'],
                'excerpt' => self::excerpt($hit['section']['text'], $words),
            ];
        }

        return ['slug' => $slug, 'title' => $title, 'score' => $score, 'sections' => $listed];
    }

    /**
     * A topic cut at its `##` headings, as plain text; text before the first heading is a section
     * with none.
     *
     * @param string $markdown Markdown
     * @return list<array{heading: string|null, anchor: string|null, text: string}>
     */
    public static function sections(string $markdown): array
    {
        $markdown = (string)preg_replace('/^#\s+.+?(\r?\n|$)/', '', $markdown, 1);
        $sections = [];
        $heading = null;
        $lines = [];
        $fenced = false;
        foreach (preg_split('/\r?\n/', $markdown) ?: [] as $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $fenced = !$fenced;
            }
            if (!$fenced && preg_match('/^##\s+(.+?)\s*#*\s*$/', $line, $m)) {
                $sections = self::closed($sections, $heading, $lines);
                $heading = $m[1];
                $lines = [];
                continue;
            }
            $lines[] = $line;
        }

        return self::closed($sections, $heading, $lines);
    }

    /**
     * @param list<array{heading: string|null, anchor: string|null, text: string}> $sections Sections so far
     * @param string|null $heading Raw heading
     * @param list<string> $lines Lines
     * @return list<array{heading: string|null, anchor: string|null, text: string}>
     */
    private static function closed(array $sections, ?string $heading, array $lines): array
    {
        $text = self::plain(implode("\n", $lines));
        if ($text !== '' || $heading !== null) {
            $sections[] = [
                'heading' => $heading === null ? null : self::plain(HelpTopics::headingText($heading)),
                'anchor' => $heading === null ? null : HelpTopics::anchor(self::plain($heading)),
                'text' => $text,
            ];
        }

        return $sections;
    }

    /**
     * Markdown and HTML down to the words a reader sees.
     *
     * @param string $markdown Markdown
     * @return string
     */
    public static function plain(string $markdown): string
    {
        $text = (string)preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $markdown);
        $text = (string)preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(' :ai:', '', $text);
        $text = (string)preg_replace('/^\s{0,3}(#{1,6}|>|[-*+]|\d+\.)\s+/m', '', $text);
        $text = (string)preg_replace('/^\s*\|?[\s:|-]+\|[\s:|-]*$/m', ' ', $text);
        $text = str_replace(['**', '__', '`', '|'], ['', '', '', ' '], $text);
        $text = (string)preg_replace('/(?<!\w)[*_](\S(?:.*?\S)?)[*_](?!\w)/u', '$1', $text);

        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Lower case without accents, one character for one character, so an offset in the folded text
     * is the same offset in the original.
     *
     * @param string $text Text
     * @return string
     */
    public static function fold(string $text): string
    {
        $out = '';
        foreach (mb_str_split($text) as $char) {
            $lower = mb_strtolower($char);
            $bare = (string)preg_replace('/\p{Mn}+/u', '', (string)Normalizer::normalize($lower, Normalizer::FORM_D));
            $out .= mb_strlen($bare) === 1 ? $bare : (mb_strlen($lower) === 1 ? $lower : $char);
        }

        return $out;
    }

    /**
     * @param string $folded Folded text
     * @param string $word Folded word
     * @return int
     */
    private static function count(string $folded, string $word): int
    {
        return (int)preg_match_all('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '/u', $folded);
    }

    /**
     * A stretch of text around the first match, escaped, with the words in <mark>.
     *
     * @param string $text Plain text
     * @param list<string> $words Folded words
     * @return string
     */
    private static function excerpt(string $text, array $words): string
    {
        $folded = self::fold($text);
        $pattern = '/(?<![\p{L}\p{N}])(' . implode('|', array_map(fn(string $w) => preg_quote($w, '/'), $words)) . ')/u';
        $first = preg_match($pattern, $folded, $m, PREG_OFFSET_CAPTURE) ? mb_strlen(substr($folded, 0, $m[0][1])) : 0;
        $start = max(0, $first - self::EXCERPT_RADIUS);
        $length = 2 * self::EXCERPT_RADIUS;
        if ($start > 0) {
            $space = mb_strpos($text, ' ', $start);
            $start = $space !== false && $space < $first ? $space + 1 : $start;
        }
        $piece = mb_substr($text, $start, $length);
        $foldedPiece = mb_substr($folded, $start, $length);
        $out = '';
        $at = 0;
        if (preg_match_all($pattern, $foldedPiece, $all, PREG_OFFSET_CAPTURE)) {
            foreach ($all[1] as [$match, $byte]) {
                $offset = mb_strlen(substr($foldedPiece, 0, $byte));
                $out .= h(mb_substr($piece, $at, $offset - $at)) . '<mark>' . h(mb_substr($piece, $offset, mb_strlen($match))) . '</mark>';
                $at = $offset + mb_strlen($match);
            }
        }
        $out .= h(mb_substr($piece, $at));

        return ($start > 0 ? '… ' : '') . $out . ($start + $length < mb_strlen($text) ? ' …' : '');
    }
}
