<?php
declare(strict_types=1);

namespace App\Controller;

/**
 * Staffing processes: how people are recruited or selected, and the competencies a new hire
 * brings.
 */
class StaffingProcessesController extends CompetencySourcesController
{
    protected string $revisionsTable = 'StaffingProcesses';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Staffing process');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('Staffing processes');
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return [
            'description' => [__('Description'), 'all', __('Who is recruited or selected, what is required of them and how it is checked.')],
        ];
    }
}
