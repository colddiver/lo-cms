<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use Cake\Datasource\EntityInterface;

/**
 * Organizational units.
 */
class UnitsController extends CrudController
{
    protected string $tableName = 'Units';

    /**
     * @inheritDoc
     */
    public static function help(): array
    {
        return ['users-roles-and-units', 'units'];
    }

    protected array $translated = ['name'];
    protected array $editable = ['key', 'name', 'reference_locale', 'sort_order'];

    /**
     * @inheritDoc
     */
    protected function title(): string
    {
        return __('Units');
    }

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Unit');
    }

    /**
     * @inheritDoc
     */
    protected function columns(): array
    {
        return ['key' => [__('Key'), 'code'], 'name' => [__('Name'), 'translated'], 'sort_order' => [__('Order'), 'number']];
    }

    /**
     * @inheritDoc
     */
    protected function controls(EntityInterface $entity): array
    {
        return [
            'key' => ['label' => __('Key'), 'help' => __('Stable identifier: lower-case letters, digits and hyphens.')],
            'name' => ['label' => __('Name')],
            'reference_locale' => ['label' => __('Reference language'), 'options' => $this->localeOptions()],
            'sort_order' => ['label' => __('Order'), 'type' => 'number'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function inUse(EntityInterface $entity): bool
    {
        return $this->fetchTable('UnitMemberships')->exists(['unit_id' => $entity->get('id')]);
    }
}
