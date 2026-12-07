<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * One row of a competency table: a hierarchy node at a performance environment.
 *
 * @property int $id
 * @property int $competency_table_id
 * @property int $competency_id
 * @property int $performance_environment_id
 * @property int $sort_order
 * @property \App\Model\Entity\Competency|null $competency
 * @property \App\Model\Entity\PerformanceEnvironment|null $performance_environment
 */
class CompetencyTableItem extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'competency_id' => true,
        'performance_environment_id' => true,
        'sort_order' => true,
    ];
}
