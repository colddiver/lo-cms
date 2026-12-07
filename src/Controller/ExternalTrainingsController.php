<?php
declare(strict_types=1);

namespace App\Controller;

/**
 * External training: given by a provider outside the organization, and the competencies it gives.
 */
class ExternalTrainingsController extends CompetencySourcesController
{
    protected string $revisionsTable = 'ExternalTrainings';

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('External training');
    }

    /**
     * @inheritDoc
     */
    protected function plural(): string
    {
        return __('External training');
    }

    /**
     * @inheritDoc
     */
    protected function sections(): array
    {
        return [
            'description' => [__('Description'), 'all', __('What the training is, how long it takes, how it is assessed and how often it must be renewed.')],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function extraFields(): array
    {
        return array_merge(parent::extraFields(), ['provider']);
    }
}
