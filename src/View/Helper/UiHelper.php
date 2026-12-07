<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\I18n\Duration;
use App\I18n\Locales;
use App\Service\Help\HelpTopics;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\View\Helper;
use DateTimeInterface;
use IntlDateFormatter;

/**
 * Small presentation helpers shared by every page: dates in the reader's
 * time zone and locale, durations, untranslated markers, translation
 * fieldsets for editors.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @property \Cake\View\Helper\FormHelper $Form
 */
class UiHelper extends Helper
{
    private ?HelpTopics $helpTopics = null;

    /**
     * @var list<string>
     */
    protected array $helpers = ['Html', 'Form'];

    /**
     * A date and time in the reader's time zone and locale.
     *
     * @param \DateTimeInterface|null $value Value (UTC)
     * @return string
     */
    public function dateTime(?DateTimeInterface $value): string
    {
        if ($value === null) {
            return '';
        }
        $tz = (string)($this->getView()->get('userTimezone') ?: 'UTC');

        return (new DateTime($value))->setTimezone($tz)->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]);
    }

    /**
     * A duration stored in minutes, shown as hours and minutes.
     *
     * @param int|null $minutes Minutes
     * @return string
     */
    public function duration(?int $minutes): string
    {
        return $minutes === null ? '' : Duration::format($minutes);
    }

    /**
     * A field of a translatable record, marked when shown in its reference
     * language because no translation exists.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param string $field Field
     * @return string HTML
     */
    public function text(EntityInterface $entity, string $field): string
    {
        $value = h((string)$entity->get($field));
        if ($entity->get('_untranslated') && $value !== '') {
            $locale = (string)$entity->get('reference_locale');
            $lang = h(str_replace('_', '-', $locale));

            return '<span lang="' . $lang . '">' . $value . '</span> '
                . '<span class="badge text-bg-warning" title="' . h(__('Not translated yet; shown in its reference language.')) . '">'
                . h(__('untranslated')) . '</span>';
        }

        return $value;
    }

    /**
     * Yes / no badge.
     *
     * @param bool|null $value Value
     * @return string HTML
     */
    public function yesNo(?bool $value): string
    {
        return $value
            ? '<span class="badge text-bg-success">' . h(__('Yes')) . '</span>'
            : '<span class="badge text-bg-secondary">' . h(__('No')) . '</span>';
    }

    /**
     * Inputs for the translations of a record: one fieldset per active
     * language other than the record's reference language.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity loaded with find('translations')
     * @param array<string, array<string, mixed>> $fields Field => control options
     * @return string HTML
     */
    public function translationControls(EntityInterface $entity, array $fields): string
    {
        $reference = (string)($entity->get('reference_locale') ?: Locales::default());
        $out = '';
        foreach (Locales::active() as $locale => $name) {
            if ($locale === $reference) {
                continue;
            }
            $out .= '<fieldset class="border rounded p-3 mb-3" lang="' . h(str_replace('_', '-', $locale)) . '">';
            $out .= '<legend class="h6 float-none w-auto px-2">' . h(__('Translation: {0}', $name)) . '</legend>';
            foreach ($fields as $field => $options) {
                $out .= $this->Form->control("_translations.{$locale}.{$field}", $options + ['required' => false]);
            }
            $out .= '</fieldset>';
        }

        return $out;
    }

    /**
     * Options for a reference language select.
     *
     * @return array<string, string>
     */
    public function localeOptions(): array
    {
        return Locales::active();
    }

    /**
     * A small link to a help topic, or one of its sections (an explicit `{#id}` on the heading, the
     * same in every language). `bin/cake help_audit` checks every call names a topic and section
     * that exist, so a renamed slug fails CI instead of a reader.
     *
     * @param string $slug Topic slug
     * @param string|null $section Section anchor
     * @return string HTML
     */
    public function helpLink(string $slug, ?string $section = null): string
    {
        $topics = $this->helpTopics ??= new HelpTopics();
        $label = __('Help: {0}', $topics->title($slug, HelpTopics::language()));
        $url = ['prefix' => false, 'plugin' => false, 'controller' => 'Help', 'action' => 'view', $slug];
        if ($section !== null) {
            $url['#'] = $section;
        }

        return $this->Html->link(
            '<i class="bi bi-question-circle" aria-hidden="true"></i><span class="visually-hidden">' . h($label) . '</span>',
            $url,
            ['escape' => false, 'class' => 'help-link link-secondary', 'title' => $label],
        );
    }
}
