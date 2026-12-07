<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

class PerformanceEnvironment extends Entity
{
    use TranslateTrait;

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'code' => true,
        'name' => true,
        'definition' => true,
        'reference_locale' => true,
        'sort_order' => true,
        'active' => true,
        '_translations' => true,
    ];
}
