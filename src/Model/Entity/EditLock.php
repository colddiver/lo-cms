<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class EditLock extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['source' => true, 'foreign_key' => true, 'user_id' => true, 'expires' => true];
}
