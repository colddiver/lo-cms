<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Base for application tables: timestamps, footprint (created_by,
 * modified_by) and the audit log.
 */
abstract class AppTable extends Table
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->addBehavior('Footprint');
        $this->addBehavior('Audit');
    }
}
