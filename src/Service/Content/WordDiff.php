<?php
declare(strict_types=1);

namespace App\Service\Content;

/**
 * Word-level difference between two texts, as HTML with <del> and <ins>: what changed in a
 * reference since a translation was made.
 */
final class WordDiff
{
    private const MAX_TOKENS = 4000;

    /**
     * @param string $old Older text
     * @param string $new Newer text
     * @return string HTML
     */
    public static function html(string $old, string $new): string
    {
        $a = self::tokens($old);
        $b = self::tokens($new);
        if (count($a) > self::MAX_TOKENS || count($b) > self::MAX_TOKENS) {
            return '<del>' . nl2br(h($old)) . '</del> <ins>' . nl2br(h($new)) . '</ins>';
        }
        $n = count($a);
        $m = count($b);
        // Longest common subsequence, from the end.
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }
        $ops = [];
        $i = 0;
        $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                $ops[] = ['=', $a[$i]];
                $i++;
                $j++;
            } elseif ($j < $m && ($i === $n || $lcs[$i][$j + 1] >= $lcs[$i + 1][$j])) {
                $ops[] = ['+', $b[$j]];
                $j++;
            } else {
                $ops[] = ['-', $a[$i]];
                $i++;
            }
        }

        return nl2br(self::render($ops));
    }

    /**
     * A run of changes is shown as what was removed, then what was added; the spaces kept between
     * changed words belong to the run, so a rewritten phrase reads as one, not word by word.
     *
     * @param list<array{0: string, 1: string}> $ops Operations: = kept, - removed, + added
     * @return string HTML
     */
    private static function render(array $ops): string
    {
        $out = '';
        $count = count($ops);
        $k = 0;
        while ($k < $count) {
            if ($ops[$k][0] === '=') {
                $out .= h($ops[$k][1]);
                $k++;
                continue;
            }
            $removed = '';
            $added = '';
            while ($k < $count) {
                [$op, $token] = $ops[$k];
                if ($op === '-') {
                    $removed .= $token;
                } elseif ($op === '+') {
                    $added .= $token;
                } elseif (trim($token) === '' && $k + 1 < $count && $ops[$k + 1][0] !== '=') {
                    $removed .= $token;
                    $added .= $token;
                } else {
                    break;
                }
                $k++;
            }
            $out .= ($removed !== '' ? '<del>' . h($removed) . '</del>' : '') . ($added !== '' ? '<ins>' . h($added) . '</ins>' : '');
        }

        return $out;
    }

    /**
     * Words and the spaces between them.
     *
     * @param string $text Text
     * @return list<string>
     */
    private static function tokens(string $text): array
    {
        return preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
