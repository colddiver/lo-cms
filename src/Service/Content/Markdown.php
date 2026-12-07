<?php
declare(strict_types=1);

namespace App\Service\Content;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;

/**
 * Rich text: Markdown rendered and made safe on the server. Raw HTML is escaped and unsafe links
 * dropped, so whatever an author (or a model) writes cannot inject markup.
 *
 * - `attachment:<file name>` in a link or an image points to one of the document's attachments;
 *   the resolver turns the name into a URL (an unknown name is shown as plain text, marked).
 * - Headings are shifted down (`#` becomes a level-3 heading on a page whose title is level 1
 *   and whose sections are level 2), so a document's text never outranks the page around it.
 */
final class Markdown
{
    public const ATTACHMENT_SCHEME = 'attachment:';

    /**
     * @param callable(string): (string|null)|null $resolver File name to URL, null when unknown
     * @param int $headingOffset Levels added to every heading
     */
    public function __construct(private $resolver = null, private readonly int $headingOffset = 2)
    {
    }

    /**
     * @param string|null $markdown Markdown
     * @return string Safe HTML
     */
    public function render(?string $markdown): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        return (string)$this->converter()->convert($markdown);
    }

    /**
     * File names a text refers to with `attachment:`.
     *
     * @param string|null $markdown Markdown
     * @return list<string>
     */
    public static function attachmentNames(?string $markdown): array
    {
        preg_match_all('/\]\(\s*<?' . preg_quote(self::ATTACHMENT_SCHEME, '/') . '([^)>\s]+)>?(?:\s+"[^"]*")?\s*\)/u', (string)$markdown, $m);

        return array_values(array_unique(array_map('rawurldecode', $m[1])));
    }

    /**
     * @return \League\CommonMark\MarkdownConverter
     */
    private function converter(): MarkdownConverter
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
            'default_attributes' => [Table::class => ['class' => 'table table-sm']],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new AutolinkExtension());
        $environment->addExtension(new StrikethroughExtension());
        $environment->addExtension(new DefaultAttributesExtension());
        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event): void {
            foreach ($event->getDocument()->iterator() as $node) {
                if ($node instanceof Heading) {
                    $node->setLevel(min(6, $node->getLevel() + $this->headingOffset));
                } elseif (($node instanceof Link || $node instanceof Image) && str_starts_with($node->getUrl(), self::ATTACHMENT_SCHEME)) {
                    $name = rawurldecode(substr($node->getUrl(), strlen(self::ATTACHMENT_SCHEME)));
                    $url = $this->resolver !== null ? ($this->resolver)($name) : null;
                    if ($url !== null) {
                        $node->setUrl($url);
                        if ($node instanceof Image) {
                            $node->data->set('attributes/class', 'img-fluid');
                        }
                    } else {
                        $node->replaceWith(new Text('[' . __('missing attachment: {0}', $name) . ']'));
                    }
                }
            }
        });

        return new MarkdownConverter($environment);
    }
}
