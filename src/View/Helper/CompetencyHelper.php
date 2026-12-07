<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Model\Entity\Competency;
use App\Model\Table\CompetenciesTable;
use Cake\Datasource\EntityInterface;
use Cake\View\Helper;

/**
 * Competencies and environments as the screens show them.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 */
class CompetencyHelper extends Helper
{
    /**
     * @var array<string>
     */
    protected array $helpers = ['Html'];

    /**
     * A node's text, marked when part of it is shown untranslated. The verb must be contained.
     *
     * @param \App\Model\Entity\Competency $competency Node
     * @return string HTML
     */
    public function text(Competency $competency): string
    {
        $text = h($competency->text);
        $untranslated = $competency->get('_untranslated') || ($competency->isSub() && $competency->verb?->get('_untranslated'));
        if (!$competency->get('active')) {
            $text = '<span class="text-decoration-line-through">' . $text . '</span>';
        }
        if ($untranslated) {
            $text .= ' <span class="badge text-bg-warning" title="' . h(__('Not translated yet; shown in its reference language.')) . '">'
                . h(__('untranslated')) . '</span>';
        }

        return $text;
    }

    /**
     * A node's text as a link to its page.
     *
     * @param \App\Model\Entity\Competency $competency Node
     * @return string HTML
     */
    public function link(Competency $competency): string
    {
        $url = ['prefix' => false, 'plugin' => false, 'controller' => 'Competencies', 'action' => 'view', $competency->id];

        return $this->Html->link($this->text($competency), $url, ['escape' => false]);
    }

    /**
     * The level as a small label.
     *
     * @param string $level Level
     * @return string HTML
     */
    public function level(string $level): string
    {
        $classes = [
            CompetenciesTable::AREA => 'text-bg-dark',
            CompetenciesTable::GENERAL => 'text-bg-primary',
            CompetenciesTable::SPECIFIC => 'text-bg-info',
            CompetenciesTable::SUB => 'text-bg-light border',
        ];

        return '<span class="badge ' . ($classes[$level] ?? 'text-bg-secondary') . '">' . h(CompetenciesTable::levelOptions()[$level] ?? $level) . '</span>';
    }

    /**
     * An environment as its code, with its name for pointer and screen reader.
     *
     * @param \Cake\Datasource\EntityInterface|null $environment Environment
     * @return string HTML
     */
    public function environment(?EntityInterface $environment): string
    {
        if ($environment === null) {
            return '';
        }

        return '<span class="badge text-bg-secondary env-badge" title="' . h((string)$environment->get('name')) . '">'
            . h((string)$environment->get('code'))
            . '<span class="visually-hidden"> ' . h((string)$environment->get('name')) . '</span></span>';
    }

    /**
     * The guideline's warning sign with its message.
     *
     * @param string|null $warning Warning
     * @return string HTML
     */
    public function warning(?string $warning): string
    {
        if ($warning === null) {
            return '';
        }

        return '<span class="text-warning-emphasis small"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> ' . h($warning) . '</span>';
    }
}
