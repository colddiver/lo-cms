<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use Cake\Datasource\EntityInterface;

/**
 * Performance environments (N, X, A, S, O, P by default; configurable).
 */
class PerformanceEnvironmentsController extends CrudController
{
    protected string $tableName = 'PerformanceEnvironments';

    /**
     * @inheritDoc
     */
    public static function help(): array
    {
        return ['taxonomy-and-lists', 'environments'];
    }

    protected array $translated = ['name', 'definition'];
    protected array $editable = ['code', 'name', 'definition', 'reference_locale', 'sort_order', 'active'];

    /**
     * @inheritDoc
     */
    protected function title(): string
    {
        return __('Performance environments');
    }

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Performance environment');
    }

    /**
     * @inheritDoc
     */
    protected function columns(): array
    {
        return [
            'code' => [__('Code'), 'code'],
            'name' => [__('Name'), 'translated'],
            'definition' => [__('Definition'), 'translated'],
            'active' => [__('Active'), 'bool'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function controls(EntityInterface $entity): array
    {
        return [
            'code' => ['label' => __('Code'), 'maxlength' => 8],
            'name' => ['label' => __('Name')],
            'definition' => ['label' => __('Definition'), 'type' => 'textarea', 'rows' => 3],
            'reference_locale' => ['label' => __('Reference language'), 'options' => $this->localeOptions()],
            'sort_order' => ['label' => __('Order'), 'type' => 'number'],
            'active' => ['label' => __('Active'), 'type' => 'checkbox'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function inUse(EntityInterface $entity): bool
    {
        // Competency tables and learning activities refer to environments.
        return true;
    }
}
