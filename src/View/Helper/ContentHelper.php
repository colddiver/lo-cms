<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Model\Behavior\TranslationStatusBehavior;
use App\Service\Content\Markdown;
use Cake\Datasource\EntityInterface;
use Cake\I18n\I18n;
use Cake\I18n\Number;
use Cake\View\Helper;

/**
 * Document text on pages: Markdown rendered safely, `attachment:` links pointing to the document's
 * files, text shown in its reference language marked as such.
 *
 * @property \Cake\View\Helper\UrlHelper $Url
 */
class ContentHelper extends Helper
{
    /**
     * @var list<string>
     */
    protected array $helpers = ['Url'];

    /**
     * A rich-text field of a document.
     *
     * @param \Cake\Datasource\EntityInterface $document Document read in the current locale
     * @param string $field Field
     * @param iterable<\Cake\Datasource\EntityInterface> $attachments The document's attachments
     * @return string HTML (empty when the field is empty)
     */
    public function markdown(EntityInterface $document, string $field, iterable $attachments = []): string
    {
        $html = $this->render((string)$document->get($field), $attachments);
        if ($html === '') {
            return '';
        }
        $lang = '';
        if ($document->get('_untranslated') && $document->get('reference_locale')) {
            $lang = ' lang="' . h(str_replace('_', '-', (string)$document->get('reference_locale'))) . '"';
        }

        return '<div class="doc-text"' . $lang . '>' . $html . '</div>';
    }

    /**
     * Markdown with attachment links resolved.
     *
     * @param string|null $markdown Markdown
     * @param iterable<\Cake\Datasource\EntityInterface> $attachments Attachments
     * @return string HTML
     */
    public function render(?string $markdown, iterable $attachments = []): string
    {
        $urls = [];
        foreach ($attachments as $attachment) {
            $urls[(string)$attachment->get('filename')] = $this->url($attachment);
        }

        return (new Markdown(fn(string $name): ?string => $urls[$name] ?? null))->render($markdown);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $attachment Attachment
     * @return string
     */
    public function url(EntityInterface $attachment): string
    {
        return $this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'Attachments', 'action' => 'view', $attachment->get('id')]);
    }

    /**
     * Badge for a document read in a language it is not (yet, or no longer) translated into.
     *
     * @param \Cake\Datasource\EntityInterface $document Document read in the current locale
     * @return string HTML
     */
    public function languageBadge(EntityInterface $document): string
    {
        if ($document->get('_untranslated') && $document->get('reference_locale') !== I18n::getLocale()) {
            return '<span class="badge text-bg-warning" title="' . h(__('Not translated yet; shown in its reference language.')) . '">'
                . h(__('untranslated')) . '</span>';
        }

        return $this->statusBadge($document->get('translation_status'));
    }

    /**
     * Badge for a translation status (nothing for a current translation).
     *
     * @param string|null $status Status
     * @return string HTML
     */
    public function statusBadge(?string $status): string
    {
        return match ($status) {
            TranslationStatusBehavior::OUTDATED => '<span class="badge text-bg-warning" title="'
                . h(__('The reference text changed since this translation was made.')) . '">' . h(__('Translation outdated')) . '</span>',
            TranslationStatusBehavior::REVIEW => '<span class="badge text-bg-info" title="'
                . h(__('Produced by a model; a person has not reviewed it yet.')) . '">' . h(__('Translation needs review')) . '</span>',
            default => '',
        };
    }

    /**
     * File size for people.
     *
     * @param int $bytes Bytes
     * @return string
     */
    public function size(int $bytes): string
    {
        return Number::toReadableSize($bytes);
    }
}
