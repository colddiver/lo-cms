<?php
declare(strict_types=1);

namespace App\Service\Publications;

use App\I18n\Locales;
use App\Model\Entity\Publication;
use App\Model\Table\AttachmentsTable;
use App\Model\Table\PublicationsTable;
use App\Service\Content\Markdown;
use App\View\AppView;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Cake\View\ViewBuilder;
use InvalidArgumentException;
use Throwable;

/**
 * Generates a manual: reads the course in the manual's language, renders it as a PDF, keeps the
 * file and records the publication with its bill of material and warnings.
 */
class Publisher
{
    use LocatorAwareTrait;

    /**
     * Settings key of the copyright or licence page (locale => Markdown).
     */
    public const LICENCE_SETTING = 'publications.licence';

    /**
     * @param \App\Service\Publications\PdfRenderer $renderer Renderer
     */
    public function __construct(private PdfRenderer $renderer = new PdfRenderer())
    {
    }

    /**
     * @param int $courseId Course
     * @param string $type Publication::TYPES
     * @param string $release Publication::RELEASES
     * @param string $locale An active locale
     * @param string|null $userId Who generates it
     * @return \App\Model\Entity\Publication
     */
    public function publish(int $courseId, string $type, string $release, string $locale, ?string $userId = null): Publication
    {
        if (!in_array($type, Publication::TYPES, true) || !in_array($release, Publication::RELEASES, true) || !Locales::isActive($locale)) {
            throw new InvalidArgumentException('Unknown manual, release or language.');
        }
        $generated = DateTime::now();
        $previous = I18n::getLocale();
        I18n::setLocale($locale);
        try {
            $content = (new ManualContent())->build($courseId, $type, $release === Publication::OFFICIAL);
            $licence = $this->licence($locale, $content['warnings']);
            $result = $this->renderer->render(
                fn(array $pages): string => $this->html($content, $type, $release, $licence, $pages, $generated),
                $this->running($content, $type, $release, $generated),
            );
        } finally {
            I18n::setLocale($previous);
        }

        $directory = PublicationsTable::directory();
        if (!is_dir($directory)) {
            mkdir($directory, 0770, true);
        }
        $stored = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents($directory . $stored, $result['pdf']);

        /** @var \App\Model\Table\PublicationsTable $table */
        $table = $this->fetchTable('Publications');
        $publication = $table->newEmptyEntity();
        $publication->patch([
            'course_id' => $courseId,
            'type' => $type,
            'release' => $release,
            'locale' => $locale,
            'stored_name' => $stored,
            'size' => strlen($result['pdf']),
            'pages' => $result['pages'],
            'warnings' => $content['warnings'] ?: null,
            'created_by' => $userId,
            'publication_items' => array_map(
                fn(array $item, int $i) => $table->PublicationItems->newEntity($item + ['sort_order' => $i], ['accessibleFields' => ['*' => true]]),
                $content['items'],
                array_keys($content['items']),
            ),
        ], ['guard' => false]);
        try {
            $table->saveOrFail($publication, ['associated' => ['PublicationItems']]);
        } catch (Throwable $e) {
            unlink($directory . $stored);
            throw $e;
        }

        return $publication;
    }

    /**
     * The copyright or licence page in the manual's language (Markdown), if the administrator set
     * one. A page set only in other languages is used as it is, with a warning.
     *
     * @param string $locale Locale
     * @param list<string> $warnings Warnings, added to
     * @return string|null Markdown
     */
    private function licence(string $locale, array &$warnings): ?string
    {
        /** @var \App\Model\Table\SettingsTable $settings */
        $settings = $this->fetchTable('Settings');
        $pages = array_filter((array)$settings->getValue(self::LICENCE_SETTING, []), fn($text) => trim((string)$text) !== '');
        if ($pages === []) {
            return null;
        }
        if (isset($pages[$locale])) {
            return (string)$pages[$locale];
        }
        $warnings[] = __('The copyright and licence page is not translated into {0}.', Locales::active()[$locale] ?? $locale);

        return (string)($pages[Locales::default()] ?? reset($pages));
    }

    /**
     * @param array<string, mixed> $content ManualContent::build()
     * @param string $type Type
     * @param string $release Release
     * @param \Cake\I18n\DateTime $generated When
     * @return array{header: string, footer: string, page: string, watermark: string|null}
     */
    private function running(array $content, string $type, string $release, DateTime $generated): array
    {
        $course = $content['course'];

        return [
            'header' => trim($course->get('code') . ' ' . $course->get('title')) . ' — ' . Publication::typeNames()[$type],
            'footer' => Publication::releaseNames()[$release] . ' · ' . $generated->i18nFormat('yyyy-MM-dd'),
            'page' => __('Page {0} of {1}'),
            'watermark' => $release === Publication::DRAFT ? mb_strtoupper(__('Draft')) : null,
        ];
    }

    /**
     * @param array<string, mixed> $content ManualContent::build()
     * @param string $type Type
     * @param string $release Release
     * @param string|null $licence Markdown
     * @param array<string, int> $pages Element id => page number
     * @param \Cake\I18n\DateTime $generated When
     * @return string
     */
    private function html(array $content, string $type, string $release, ?string $licence, array $pages, DateTime $generated): string
    {
        $attachments = $content['attachments'];
        $markdown = function (?string $text, string $source = '', int $id = 0) use ($attachments): string {
            $files = [];
            foreach ($attachments[$source][$id] ?? [] as $attachment) {
                $files[(string)$attachment->get('filename')] = $attachment;
            }
            $resolver = function (string $name) use ($files): ?string {
                $attachment = $files[$name] ?? null;
                if (!$attachment instanceof EntityInterface) {
                    return null;
                }
                if (AttachmentsTable::isImage($attachment) && is_file(AttachmentsTable::path($attachment))) {
                    return AttachmentsTable::path($attachment);
                }

                return Router::url(['prefix' => false, 'plugin' => false, 'controller' => 'Attachments', 'action' => 'view', $attachment->get('id')], true);
            };

            return (new Markdown($resolver, 3))->render($text);
        };

        $builder = new ViewBuilder();
        $builder->setClassName(AppView::class)
            ->setTemplatePath('Publications/pdf')
            ->setTemplate('manual')
            ->setLayout('pdf')
            ->setVars($content + [
                'type' => $type,
                'release' => $release,
                'locale' => I18n::getLocale(),
                'licence' => $licence !== null ? $markdown($licence) : null,
                'pages' => $pages,
                'markdown' => $markdown,
                'generated' => $generated,
            ]);

        return $builder->build()->render();
    }
}
