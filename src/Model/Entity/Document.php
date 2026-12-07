<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * A courseware document: a reference, learning object, learning activity or exam. Owned by units,
 * written in a reference language, translated, versioned. Controllers whitelist the fields a form
 * may set, so every field is accessible here except the key.
 *
 * @property int $id
 * @property string $title
 * @property string $reference_locale
 * @property bool $active
 * @property list<\Cake\Datasource\EntityInterface> $units
 * @property string|null $translation_status Status of the translation read in the current locale
 */
abstract class Document extends Entity
{
    use TranslateTrait;

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['*' => true, 'id' => false];

    /**
     * Ids of the owning units (loaded with the record).
     *
     * @return list<int>
     */
    public function unitIds(): array
    {
        return array_values(array_map(fn($unit) => (int)$unit->get('id'), (array)($this->units ?? [])));
    }
}
