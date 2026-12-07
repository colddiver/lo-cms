<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * The competencies external training gives.
 */
class ExternalTrainingCompetenciesTable extends CoveredCompetenciesTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('external_training_competencies');
    }
}
