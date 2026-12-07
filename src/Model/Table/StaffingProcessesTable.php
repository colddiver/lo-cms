<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\CurriculumItem;
use App\Model\Entity\StaffingProcess;

/**
 * Staffing processes: how people are recruited or selected for a job, and the competencies a
 * new hire brings (required on hiring, checked by the process).
 *
 * @method \App\Model\Entity\StaffingProcess newEmptyEntity()
 * @method \App\Model\Entity\StaffingProcess get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class StaffingProcessesTable extends CompetencySourcesTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(StaffingProcess::class);
    }

    /**
     * @inheritDoc
     */
    protected function coveredJoin(): array
    {
        return ['StaffingProcessCompetencies', 'staffing_process_id'];
    }

    /**
     * @inheritDoc
     */
    public function curriculumType(): string
    {
        return CurriculumItem::STAFFING;
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['staffing_process_units', 'staffing_process_id'];
    }
}
