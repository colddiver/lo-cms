<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

class VerbDomain extends Entity
{
    use TranslateTrait;

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'key' => true,
        'name' => true,
        'reference_locale' => true,
        'sort_order' => true,
        '_translations' => true,
    ];
}
