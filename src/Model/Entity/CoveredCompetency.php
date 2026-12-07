<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * A competency that external training or a staffing process gives, at a performance environment.
 *
 * @property int $id
 * @property int $competency_id
 * @property int $performance_environment_id
 * @property int $sort_order
 * @property \App\Model\Entity\Competency|null $competency
 * @property \App\Model\Entity\PerformanceEnvironment|null $performance_environment
 */
class CoveredCompetency extends Entity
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
