<?php
declare(strict_types=1);

namespace App\Service\Help;

use App\Policy\Roles;
use Cake\Core\Configure;
use Cake\I18n\I18n;
use Cake\Routing\Router;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;

/**
 * The in-app manual: topics written as files, rendered at /help.
 *
 * ## Why files rather than rows
 *
 * A topic describes how this application works, so it goes stale when a screen changes, not when
 * an organization's content does. As files it ships with the code it describes, is reviewed in the
 * same pull request as the change, and is the same on every installation. What that gives up (a
 * table's guarantee that nothing is missing) is given back by {@see \App\Command\HelpAuditCommand},
 * which runs in CI.
 *
 * ## Layout
 *
 *     resources/help/manifest.php          slug => audience, icon, section, position
 *     resources/help/<slug>/en.md          the topic, one file per interface language
 *     resources/help/<slug>/fr.md
 *     resources/help/<slug>/figures/*.svg  drawings, referenced as ordinary Markdown images
 *     resources/help/<slug>/figures/*.<language>.png  screenshots, generated (see Figures)
 *
 * Files are named by language, not locale, so `en_CA` and a future `en_GB` share a topic. The
 * title is the first `#` heading of each file, so translating a topic translates its title in the
 * same edit; the manifest holds no titles.
 *
 * ## Section anchors
 *
 * Every `##` heading gets an id from its words, so a link to a section survives a section being
 * added above it. Those ids differ between languages, so a heading a screen links to carries an
 * explicit id that is the same in every language: `## Inviting a user {#inviting}`. The audit checks
 * that each `Ui->helpLink()` anchor exists in every language.
 */
class HelpTopics
{
    public const AUDIENCE_EVERYONE = 'everyone';
    public const AUDIENCE_SUPERUSER = 'superuser';

    /**
     * Audiences in widening order: a topic for a role is readable by that role and every role
     * after it. Superusers read everything.
     *
     * @var list<string>
     */
    public const ROLE_ORDER = [Roles::READER, Roles::INSTRUCTOR, Roles::COMPETENCY_MANAGER, Roles::PUBLISHER, Roles::ADMIN];

    /**
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $manifest = null;

    /**
     * @param string $root Where the topics live; the audit and the tests point elsewhere.
     */
    public function __construct(private readonly string $root = RESOURCES . 'help' . DS)
    {
    }

    /**
     * The interface languages, from the configured locales (`en_CA` => `en`). Read from
     * configuration rather than the languages table, so the audit runs without a database.
     *
     * @return list<string>
     */
    public static function languages(): array
    {
        $out = [];
        foreach (array_keys((array)Configure::read('LoCms.locales', ['en_CA' => 'English'])) as $locale) {
            $language = strtolower(substr((string)$locale, 0, 2));
            if (!in_array($language, $out, true)) {
                $out[] = $language;
            }
        }

        return $out ?: ['en'];
    }

    /**
     * The language the reader is being served.
     *
     * @return string
     */
    public static function language(): string
    {
        $language = strtolower(substr(I18n::getLocale(), 0, 2));

        return in_array($language, self::languages(), true) ? $language : self::languages()[0];
    }

    /**
     * Every topic in reading order, skipping any that has no directory yet (a planned topic must
     * not put a dead link in front of a reader).
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return array_filter($this->manifest(), fn(array $entry) => is_dir($this->root . $entry['slug']));
    }

    /**
     * What this reader may open, grouped by section, in reading order, with titles.
     *
     * @param array<string, mixed>|null $user The identity's data, null when signed out.
     * @param string $language Reader's language
     * @return array<string, list<array<string, mixed>>>
     */
    public function forReader(?array $user, string $language): array
    {
        $sections = [];
        foreach ($this->all() as $slug => $entry) {
            if ($this->mayRead($user, (string)$entry['audience'])) {
                $entry['title'] = $this->title($slug, $language);
                $sections[(string)$entry['section']][] = $entry;
            }
        }

        return $sections;
    }

    /**
     * Whether a reader may open a topic for an audience.
     *
     * Signed-out readers (guest access) see only `everyone` topics. An audience nobody recognises
     * reads as `superuser`: a typo in the manifest hides a topic rather than exposing one.
     *
     * @param array<string, mixed>|null $user User data
     * @param string $audience Audience from the manifest
     * @return bool
     */
    public function mayRead(?array $user, string $audience): bool
    {
        if ($audience === self::AUDIENCE_EVERYONE) {
            return true;
        }
        if ($user === null) {
            return false;
        }
        if (!empty($user['is_superuser'])) {
            return true;
        }
        $needed = array_search($audience, self::ROLE_ORDER, true);
        $has = array_search($user['role'] ?? null, self::ROLE_ORDER, true);

        return $needed !== false && $has !== false && $has >= $needed;
    }

    /**
     * Whether an audience is one the manifest may use.
     *
     * @param string $audience Audience
     * @return bool
     */
    public static function isAudience(string $audience): bool
    {
        return in_array($audience, [self::AUDIENCE_EVERYONE, self::AUDIENCE_SUPERUSER, ...self::ROLE_ORDER], true);
    }

    /**
     * @param string $slug Slug
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        return $this->all()[$slug] ?? null;
    }

    /**
     * The topic's title: the first `#` heading of the file the reader would be shown, or the slug
     * when there is none (the audit fails on that separately).
     *
     * @param string $slug Slug
     * @param string $language Language
     * @return string
     */
    public function title(string $slug, string $language): string
    {
        $resolved = $this->languageFor($slug, $language);
        $markdown = $resolved === null ? null : $this->markdown($slug, $resolved);
        if ($markdown !== null && preg_match('/^#\s+(.+?)\s*$/m', $markdown, $m)) {
            return $m[1];
        }

        return $slug;
    }

    /**
     * A topic as HTML, and the language it actually came from.
     *
     * @param string $slug Slug
     * @param string $language Language asked for
     * @return array{html: string, language: string}|null
     */
    public function render(string $slug, string $language): ?array
    {
        $resolved = $this->languageFor($slug, $language);
        if ($resolved === null) {
            return null;
        }
        // The title becomes the page's <h1>; left in the body it would be a second title.
        $markdown = (string)preg_replace('/^#\s+.+?(\r?\n|$)/', '', (string)$this->markdown($slug, $resolved), 1);
        $html = $this->converter()->convert($markdown)->getContent();
        $html = (new Figures())->inline($html, $this->figureDirectory($slug), Router::url('/help/' . $slug . '/figures/'));

        return ['html' => self::withAnchors($html), 'language' => $resolved];
    }

    /**
     * A topic's Markdown in one language, or null when it was never written.
     *
     * @param string $slug Slug
     * @param string $language Language
     * @return string|null
     */
    public function markdown(string $slug, string $language): ?string
    {
        $file = $this->root . $slug . DS . $language . '.md';

        return is_file($file) ? (string)file_get_contents($file) : null;
    }

    /**
     * The fragment a heading is reached by: its explicit `{#id}`, or its words folded and hyphenated.
     *
     * @param string $heading Heading text
     * @return string
     */
    public static function anchor(string $heading): string
    {
        if (preg_match('/\{#([a-z0-9][a-z0-9-]*)\}\s*$/', $heading, $m)) {
            return $m[1];
        }
        $words = str_replace(':ai:', '', $heading);
        $slug = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', HelpSearch::fold($words)), '-');

        return $slug === '' ? 'section' : $slug;
    }

    /**
     * Heading text without its explicit `{#id}`.
     *
     * @param string $heading Heading
     * @return string
     */
    public static function headingText(string $heading): string
    {
        return rtrim((string)preg_replace('/\s*\{#[a-z0-9][a-z0-9-]*\}\s*$/', '', $heading));
    }

    /**
     * An id on every `<h2>`, from {@see anchor()}; a repeated heading takes a number after the first.
     *
     * @param string $html Rendered topic
     * @return string
     */
    public static function withAnchors(string $html): string
    {
        $used = [];

        return (string)preg_replace_callback('/<h2>(.*?)<\/h2>/s', function (array $m) use (&$used): string {
            $id = self::anchor(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $used[$id] = ($used[$id] ?? 0) + 1;
            $id .= $used[$id] > 1 ? '-' . $used[$id] : '';

            return '<h2 id="' . h($id) . '">' . self::headingText($m[1]) . '</h2>';
        }, $html);
    }

    /**
     * Every `##` anchor of one file, explicit or derived.
     *
     * @param string $slug Slug
     * @param string $language Language
     * @return list<string>
     */
    public function anchors(string $slug, string $language): array
    {
        return array_map(fn(array $s) => (string)$s['anchor'], array_filter(
            HelpSearch::sections((string)$this->markdown($slug, $language)),
            fn(array $s) => $s['anchor'] !== null,
        ));
    }

    /**
     * The theme's table classes on tables Markdown cannot carry them on (left alone if classed).
     *
     * @param string $html Rendered topic
     * @param string $class Classes
     * @return string
     */
    public static function withTableClass(string $html, string $class): string
    {
        return (string)preg_replace('/<table(?![^>]*\sclass=)/i', '<table class="' . h($class) . '"', $html);
    }

    /**
     * The AI mark where a heading wrote `:ai:`, as the screens mark AI-assisted features.
     *
     * @param string $html Rendered topic
     * @param string $mark The mark's markup
     * @return string
     */
    public static function withAiMark(string $html, string $mark): string
    {
        return str_replace(' :ai:', ' ' . $mark, $html);
    }

    /**
     * Languages a topic is written in.
     *
     * @param string $slug Slug
     * @return list<string>
     */
    public function locales(string $slug): array
    {
        return array_values(array_filter(self::languages(), fn($l) => is_file($this->root . $slug . DS . $l . '.md')));
    }

    /**
     * The language a topic will be shown in: asked for, then the first interface language, then
     * whatever exists.
     *
     * @param string $slug Slug
     * @param string $language Language asked for
     * @return string|null
     */
    public function languageFor(string $slug, string $language): ?string
    {
        $written = $this->locales($slug);
        foreach ([$language, self::languages()[0]] as $candidate) {
            if (in_array($candidate, $written, true)) {
                return $candidate;
            }
        }

        return $written[0] ?? null;
    }

    /**
     * Figures each language of a topic refers to.
     *
     * @param string $slug Slug
     * @return array<string, list<string>>
     */
    public function figureReferences(string $slug): array
    {
        $out = [];
        foreach ($this->locales($slug) as $language) {
            preg_match_all('/!\[[^\]]*\]\(figures\/([^)\s]+)\)/', (string)$this->markdown($slug, $language), $m);
            $out[$language] = array_values(array_unique($m[1]));
        }

        return $out;
    }

    /**
     * @param string $slug Slug
     * @return string
     */
    public function figureDirectory(string $slug): string
    {
        return $this->root . $slug . DS . 'figures' . DS;
    }

    /**
     * @return string
     */
    public function root(): string
    {
        return $this->root;
    }

    /**
     * The manifest with defaults, in reading order. Unknown audiences are kept as written (they
     * read as superuser in {@see mayRead()}) so the audit can name them.
     *
     * @return array<string, array<string, mixed>>
     */
    public function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }
        $file = $this->root . 'manifest.php';
        $raw = is_file($file) ? (array)include $file : [];
        $out = [];
        foreach ($raw as $slug => $entry) {
            $entry = (array)$entry + [
                'audience' => self::AUDIENCE_SUPERUSER,
                'section' => 'Other',
                'icon' => 'bi-book',
                'position' => 999,
            ];
            $entry['slug'] = (string)$slug;
            $out[(string)$slug] = $entry;
        }
        uasort($out, fn(array $a, array $b): int => $a['position'] <=> $b['position']);

        return $this->manifest = $out;
    }

    /**
     * Markdown with tables. Raw HTML is allowed: topic authors are committers whose work is read in
     * a pull request, unlike user content, which goes through HTMLPurifier.
     *
     * @return \League\CommonMark\MarkdownConverter
     */
    private function converter(): MarkdownConverter
    {
        $environment = new Environment(['html_input' => 'allow', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());

        return new MarkdownConverter($environment);
    }
}
