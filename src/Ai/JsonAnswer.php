<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * Reading a model's JSON answer: the object it wrote, without code fences or a sentence around it.
 */
final class JsonAnswer
{
    /**
     * @param string $text Answer
     * @return array<string, mixed>|null The decoded object, or null when there is none
     */
    public static function decode(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.+?)```/s', $text, $m)) {
            $text = trim($m[1]);
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $data = json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($data) && !array_is_list($data) ? $data : null;
    }
}
