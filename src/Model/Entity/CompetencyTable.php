<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * What one job or role requires: hierarchy nodes, each at a performance environment.
 *
 * @property int $id
 * @property string $key
 * @property string $title
 * @property string|null $job
 * @property string|null $owner
 * @property string|null $description
 * @property bool $active
 * @property list<\App\Model\Entity\CompetencyTableItem> $competency_table_items
 */
class CompetencyTable extends Entity
{
    use TranslateTrait;

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'key' => true,
        'title' => true,
        'job' => true,
        'owner' => true,
        'description' => true,
        'reference_locale' => true,
        'active' => true,
        'competency_table_items' => true,
        '_translations' => true,
    ];
}
