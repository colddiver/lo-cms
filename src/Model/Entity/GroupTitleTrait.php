<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\I18n\I18n;

/**
 * Outline rows whose groups have a title in the document's reference language (`title`) and the
 * other languages in `title_translations` (locale => title).
 */
trait GroupTitleTrait
{
    /**
     * A group's title in a language, falling back to the reference title.
     *
     * @param string $referenceLocale The document's reference language
     * @param string|null $locale Locale (default: the current one)
     * @return array{0: string, 1: bool} The title, and whether it is the reference title shown for a missing translation
     */
    public function groupTitle(string $referenceLocale, ?string $locale = null): array
    {
        $locale ??= I18n::getLocale();
        $title = (string)$this->get('title');
        if ($locale === $referenceLocale) {
            return [$title, false];
        }
        $translated = trim((string)($this->get('title_translations')[$locale] ?? ''));

        return $translated !== '' ? [$translated, false] : [$title, true];
    }
}
