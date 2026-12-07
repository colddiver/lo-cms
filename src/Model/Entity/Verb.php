<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

class Verb extends Entity
{
    use TranslateTrait;

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'verb_domain_id' => true,
        'key' => true,
        'name' => true,
        'definition' => true,
        'rank' => true,
        'complexity' => true,
        'reference_locale' => true,
        'sort_order' => true,
        'active' => true,
        '_translations' => true,
    ];
}
