<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Help\Figures;
use App\Service\Help\HelpTopics;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\Parser\PoFileParser;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * Checks the in-app manual and fails the build when it is wrong.
 *
 * The manual lives in files (see {@see HelpTopics}), so nothing a database would enforce is
 * enforced for it. This command is that missing constraint. It fails on:
 *
 *  1. a manifest topic missing one of the interface languages;
 *  2. a topic file without a `#` heading;
 *  3. a figure referenced but missing, or a figure file nothing references, or a screenshot
 *     referenced from a topic file in another language than its name says;
 *  4. a figure label token not in the catalogue of its domain;
 *  5. a manifest section name not in the catalogue;
 *  6. a topic directory with no manifest entry;
 *  7. a manifest audience or icon spelled wrong;
 *  8. a help link (`Ui->helpLink()` in a template, a controller's static `help()` or `helpSlug()`) naming a topic or
 *     section that does not exist in every language.
 *
 * What it cannot catch is a missing topic: nothing knows a screen was added. Nor can it tell that a
 * label is translated *wrongly*; read the rendered page in the other language.
 *
 *     bin/cake help_audit
 */
class HelpAuditCommand extends Command
{
    /**
     * @var list<string>
     */
    private array $problems = [];

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Check the in-app manual: languages, headings, figures and their labels, sections, help links.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(static::getDescription())
            ->addOption('root', ['help' => 'Help directory (default resources/help).'])
            ->addOption('templates', ['help' => 'Templates directory to scan for help links (default templates).']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io IO
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $root = $args->getOption('root');
        $topics = new HelpTopics($root ? rtrim((string)$root, DS) . DS : RESOURCES . 'help' . DS);
        $templates = (string)($args->getOption('templates') ?: ROOT . DS . 'templates');
        $this->problems = [];

        $catalogue = $this->catalogue(null);
        $this->checkOrphans($topics);
        foreach ($topics->manifest() as $slug => $entry) {
            $this->checkEntry($slug, $entry, $catalogue);
            if (!is_dir($topics->root() . $slug)) {
                continue;
            }
            $this->checkLanguages($topics, $slug);
            $this->checkFigures($topics, $slug);
        }
        $links = $this->templateLinks($templates);
        if (!$args->getOption('templates')) {
            $links = array_merge($links, $this->controllerLinks());
        }
        foreach ($links as [$where, $slug, $section]) {
            $this->checkLink($topics, $where, $slug, $section);
        }

        foreach ($this->problems as $problem) {
            $io->err($problem);
        }
        if ($this->problems) {
            $io->error(count($this->problems) . ' problem(s) in the help manual.');

            return static::CODE_ERROR;
        }
        $io->success(sprintf('The help manual is complete: %d topic(s), %d help link(s).', count($topics->all()), count($links)));

        return static::CODE_SUCCESS;
    }

    /**
     * @param \App\Service\Help\HelpTopics $topics Topics
     * @return void
     */
    private function checkOrphans(HelpTopics $topics): void
    {
        foreach (glob($topics->root() . '*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (!isset($topics->manifest()[basename($dir)])) {
                $this->problems[] = 'Topic directory not in the manifest: ' . basename($dir);
            }
        }
    }

    /**
     * @param string $slug Slug
     * @param array<string, mixed> $entry Manifest entry
     * @param array<string, true> $catalogue Message ids
     * @return void
     */
    private function checkEntry(string $slug, array $entry, array $catalogue): void
    {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $this->problems[] = "{$slug}: slug must be lowercase words joined by hyphens.";
        }
        if (!HelpTopics::isAudience((string)$entry['audience'])) {
            $this->problems[] = "{$slug}: unknown audience \"{$entry['audience']}\" (read as superuser).";
        }
        if (!preg_match('/^bi-[a-z0-9-]+$/', (string)$entry['icon'])) {
            $this->problems[] = "{$slug}: icon \"{$entry['icon']}\" is not a Bootstrap Icons name (bi-…).";
        }
        if (!isset($catalogue[(string)$entry['section']])) {
            $this->problems[] = "{$slug}: section \"{$entry['section']}\" is not in the catalogue (add it to HelpSections).";
        }
    }

    /**
     * @param \App\Service\Help\HelpTopics $topics Topics
     * @param string $slug Slug
     * @return void
     */
    private function checkLanguages(HelpTopics $topics, string $slug): void
    {
        foreach (HelpTopics::languages() as $language) {
            $markdown = $topics->markdown($slug, $language);
            if ($markdown === null) {
                $this->problems[] = "{$slug}: missing {$language}.md";
            } elseif (!preg_match('/^#\s+\S/m', $markdown)) {
                $this->problems[] = "{$slug}/{$language}.md: no # heading (the title).";
            }
        }
    }

    /**
     * @param \App\Service\Help\HelpTopics $topics Topics
     * @param string $slug Slug
     * @return void
     */
    private function checkFigures(HelpTopics $topics, string $slug): void
    {
        $dir = $topics->figureDirectory($slug);
        $referenced = [];
        foreach ($topics->figureReferences($slug) as $language => $names) {
            foreach ($names as $name) {
                $referenced[$name] = true;
                if (!is_file($dir . $name)) {
                    $this->problems[] = "{$slug}/{$language}.md: figure not found: figures/{$name}";
                }
                if (Figures::isScreenshot($name) && Figures::screenshotLanguage($name) !== $language) {
                    $this->problems[] = "{$slug}/{$language}.md: screenshot not named for this language: figures/{$name}"
                        . " (expected a name ending in .{$language}.png)";
                }
            }
        }
        foreach ([...(glob($dir . '*.svg') ?: []), ...(glob($dir . '*.png') ?: [])] as $file) {
            if (!isset($referenced[basename($file)])) {
                $this->problems[] = "{$slug}: figure nothing refers to: figures/" . basename($file);
                continue;
            }
            if (Figures::isScreenshot($file)) {
                continue;
            }
            foreach (Figures::tokens((string)file_get_contents($file)) as [$domain, $id]) {
                if (!isset($this->catalogue($domain)[$id])) {
                    $this->problems[] = sprintf('%s/figures/%s: label not in the %s catalogue: "%s"', $slug, basename($file), $domain ?? 'default', $id);
                }
            }
        }
    }

    /**
     * @param \App\Service\Help\HelpTopics $topics Topics
     * @param string $where Where the link is
     * @param string $slug Slug
     * @param string|null $section Section anchor
     * @return void
     */
    private function checkLink(HelpTopics $topics, string $where, string $slug, ?string $section): void
    {
        if ($topics->find($slug) === null) {
            $this->problems[] = "{$where}: help link to a topic that does not exist: {$slug}";

            return;
        }
        if ($section === null) {
            return;
        }
        foreach ($topics->locales($slug) as $language) {
            if (!in_array($section, $topics->anchors($slug, $language), true)) {
                $this->problems[] = "{$where}: help link to a section missing from {$slug}/{$language}.md: #{$section} (add {#{$section}} to the heading)";
            }
        }
    }

    /**
     * `Ui->helpLink('slug'[, 'section'])` calls in templates.
     *
     * @param string $dir Templates directory
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    private function templateLinks(string $dir): array
    {
        $links = [];
        if (!is_dir($dir)) {
            return $links;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = (string)file_get_contents($file->getPathname());
            preg_match_all("/helpLink\(\s*'([^']+)'\s*(?:,\s*'([^']+)')?\s*\)/", $source, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($m as $match) {
                $line = substr_count($source, "\n", 0, $match[0][1]) + 1;
                $where = substr($file->getPathname(), strlen(ROOT) + 1) . ':' . $line;
                $links[] = [$where, $match[1][0], isset($match[2]) && $match[2][1] >= 0 ? $match[2][0] : null];
            }
        }

        return $links;
    }

    /**
     * Static `help()` of the application's controllers.
     *
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    private function controllerLinks(): array
    {
        $links = [];
        $dir = APP . 'Controller';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_ends_with($file->getFilename(), 'Controller.php')) {
                continue;
            }
            $class = 'App\\Controller\\' . str_replace([DS, '.php'], ['\\', ''], substr($file->getPathname(), strlen($dir) + 1));
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }
            if ($reflection->hasMethod('help') && $reflection->getMethod('help')->isStatic()) {
                [$slug, $section] = $class::help() + [null, null];
                $links[] = [$class . '::help()', (string)$slug, $section];
            }
            // Courseware types: the shared templates link to the topic and its "editing" section.
            if ($reflection->hasMethod('helpSlug') && $reflection->getMethod('helpSlug')->isStatic()) {
                $links[] = [$class . '::helpSlug()', (string)$class::helpSlug(), null];
                $links[] = [$class . '::helpSlug()', (string)$class::helpSlug(), 'editing'];
            }
        }

        return $links;
    }

    /**
     * Message ids of a domain's catalogue (the template: what the application asks for).
     *
     * @param string|null $domain Domain, null for default
     * @return array<string, true>
     */
    private function catalogue(?string $domain): array
    {
        static $cache = [];
        $key = $domain ?? '';
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        // A domain's message ids: the application's template, or the catalogue the application
        // carries for the domain (cake_d_c/users => resources/locales/fr_CA/cake_d_c_users.po).
        $name = $domain === null ? 'default' : str_replace('/', '_', $domain);
        $file = RESOURCES . 'locales' . DS . $name . '.pot';
        if (!is_file($file)) {
            $file = (string)current(glob(RESOURCES . 'locales' . DS . '*' . DS . $name . '.po') ?: ['']);
        }
        $ids = [];
        if (is_file($file)) {
            foreach (array_keys((new PoFileParser())->parse($file)) as $id) {
                if ($id !== '') {
                    $ids[(string)$id] = true;
                }
            }
        }

        return $cache[$key] = $ids;
    }
}
