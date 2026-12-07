<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * The competencies a staffing process brings.
 */
class StaffingProcessCompetenciesTable extends CoveredCompetenciesTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('staffing_process_competencies');
    }
}
