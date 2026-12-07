<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class Language extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'locale' => true,
        'name' => true,
        'is_default' => true,
        'active' => true,
        'sort_order' => true,
    ];
}
