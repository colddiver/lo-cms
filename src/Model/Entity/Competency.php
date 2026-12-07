<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Model\Table\CompetenciesTable;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * A node of the competency hierarchy.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $level
 * @property string $key
 * @property string|null $label
 * @property int|null $verb_id
 * @property string|null $body
 * @property bool $active
 * @property \App\Model\Entity\Verb|null $verb
 * @property-read string $text
 */
class Competency extends Entity
{
    use TranslateTrait;

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'parent_id' => true,
        'level' => true,
        'key' => true,
        'label' => true,
        'verb_id' => true,
        'body' => true,
        'reference_locale' => true,
        'active' => true,
        '_translations' => true,
    ];

    /**
     * @var list<string>
     */
    protected array $_virtual = ['text'];

    /**
     * What the node says, in the language it was loaded in: "verb body" for a sub-competency
     * (the verb must be contained), the label otherwise.
     *
     * @return string
     */
    protected function _getText(): string
    {
        if ($this->get('level') !== CompetenciesTable::SUB) {
            return (string)$this->get('label');
        }
        $verb = $this->get('verb');

        return trim(($verb ? (string)$verb->get('name') : '') . ' ' . (string)$this->get('body'));
    }

    /**
     * Whether this is a sub-competency.
     *
     * @return bool
     */
    public function isSub(): bool
    {
        return $this->get('level') === CompetenciesTable::SUB;
    }
}
