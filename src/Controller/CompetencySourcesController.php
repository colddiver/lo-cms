<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Document;
use App\Model\Table\CompetencySourcesTable;
use App\Service\Competencies\CompetencyPicker;

/**
 * External training and staffing processes: a description and the competencies each gives, at an
 * environment, picked from the hierarchy. Open to every reader; written by instructors of their
 * units.
 */
abstract class CompetencySourcesController extends DocumentsController
{
    /**
     * @inheritDoc
     */
    public static function helpSlug(): string
    {
        return 'external-training-and-staffing';
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return ['covered_competencies'];
    }

    /**
     * @inheritDoc
     */
    protected function associated(): array
    {
        return ['CoveredCompetencies'];
    }

    /**
     * @inheritDoc
     */
    protected function viewContain(): array
    {
        return ['CoveredCompetencies' => ['Competencies' => ['Verbs' => ['VerbDomains']], 'PerformanceEnvironments']];
    }

    /**
     * @inheritDoc
     */
    protected function type(): string
    {
        return 'competency_sources';
    }

    /**
     * @inheritDoc
     */
    protected function formData(Document $document): void
    {
        $this->set((new CompetencyPicker())->viewVars());
    }

    /**
     * @return \App\Model\Table\CompetencySourcesTable
     */
    protected function sources(): CompetencySourcesTable
    {
        assert($this->Documents instanceof CompetencySourcesTable);

        return $this->Documents;
    }
}
