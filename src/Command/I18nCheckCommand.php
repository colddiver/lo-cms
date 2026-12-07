<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\Parser\PoFileParser;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * CI check for the interface translation:
 *
 * - templates must not contain user-visible text outside a translation
 *   function (text between tags, and title/alt/placeholder/aria-label attributes);
 * - every message of resources/locales/default.pot must be translated, not
 *   fuzzy, in each locale's default.po.
 *
 *     bin/cake i18n_check
 */
class I18nCheckCommand extends Command
{
    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Fail on template text outside translation functions and on untranslated or fuzzy catalogue entries.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(static::getDescription())
            ->addOption('locales', ['help' => 'Comma-separated locales to check.', 'default' => 'fr_CA']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io IO
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $problems = array_merge(
            $this->checkTemplates(ROOT . DS . 'templates'),
            $this->checkCatalogues(explode(',', (string)$args->getOption('locales'))),
        );
        foreach ($problems as $problem) {
            $io->err($problem);
        }
        if ($problems) {
            $io->error(count($problems) . ' problem(s).');

            return static::CODE_ERROR;
        }
        $io->success('Templates and catalogues are fully translated.');

        return static::CODE_SUCCESS;
    }

    /**
     * @param string $dir Templates directory
     * @return list<string>
     */
    public function checkTemplates(string $dir): array
    {
        $problems = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            foreach ($this->literalText((string)file_get_contents($path)) as [$line, $text]) {
                $problems[] = sprintf('%s:%d: text outside a translation function: "%s"', substr($path, strlen(ROOT) + 1), $line, $text);
            }
        }

        return $problems;
    }

    /**
     * User-visible literal text in a template: what is left after removing
     * PHP blocks, comments, scripts and styles, plus literal values of
     * user-visible attributes.
     *
     * @param string $source Template source
     * @return list<array{0: int, 1: string}> Line and text
     */
    public function literalText(string $source): array
    {
        // Replace removed parts by as many newlines, so line numbers hold.
        $blank = fn(array $m) => str_repeat("\n", substr_count($m[0], "\n")) . ' ';
        $html = (string)preg_replace_callback('/<\?(?:php|=).*?(?:\?>|\z)/s', $blank, $source);
        $html = (string)preg_replace_callback('/<!--.*?-->|<script\b.*?<\/script>|<style\b.*?<\/style>/is', $blank, $html);

        $found = [];
        // Attributes people see or hear.
        preg_match_all('/\b(title|alt|placeholder|aria-label|value)="([^"]*)"/i', $html, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[2] as $i => [$value, $offset]) {
            if (preg_match('/\p{L}{2,}/u', $value) && !($m[1][$i][0] === 'value' && !preg_match('/\s/', $value))) {
                $found[] = [substr_count($html, "\n", 0, $offset) + 1, $value];
            }
        }
        // Text between tags.
        $text = (string)preg_replace_callback('/<[^>]*>/s', $blank, $html);
        foreach (explode("\n", $text) as $n => $line) {
            $line = trim(html_entity_decode($line));
            if ($line !== '' && preg_match('/\p{L}{2,}/u', $line)) {
                $found[] = [$n + 1, $line];
            }
        }
        usort($found, fn($a, $b) => $a[0] <=> $b[0]);

        return $found;
    }

    /**
     * @param list<string> $locales Locales
     * @return list<string>
     */
    public function checkCatalogues(array $locales): array
    {
        $potFile = RESOURCES . 'locales' . DS . 'default.pot';
        if (!is_file($potFile)) {
            return ['resources/locales/default.pot is missing: run bin/cake i18n extract.'];
        }
        $parser = new PoFileParser();
        $expected = array_keys(array_filter($parser->parse($potFile), fn($k) => $k !== '', ARRAY_FILTER_USE_KEY));
        $problems = [];
        foreach ($locales as $locale) {
            $poFile = RESOURCES . 'locales' . DS . $locale . DS . 'default.po';
            if (!is_file($poFile)) {
                $problems[] = "{$locale}: default.po is missing.";
                continue;
            }
            $source = (string)file_get_contents($poFile);
            if (preg_match_all('/^#,.*\bfuzzy\b/m', $source)) {
                $problems[] = "{$locale}: default.po has fuzzy entries.";
            }
            $translations = $parser->parse($poFile);
            foreach ($expected as $msgid) {
                $value = $translations[$msgid] ?? null;
                $value = is_array($value) ? ($value['_context'][''] ?? $value) : $value;
                $empty = $value === null || $value === '' || (is_array($value) && in_array('', $value, true));
                if ($empty) {
                    $problems[] = "{$locale}: untranslated: \"{$msgid}\"";
                }
            }
        }

        return $problems;
    }
}
