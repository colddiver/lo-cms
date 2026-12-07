<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Model\Table\LookupsTable;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;

/**
 * Administrable lists: learning strategies (strategy › method) and resources.
 */
class LookupsController extends CrudController
{
    protected string $tableName = 'Lookups';

    /**
     * @inheritDoc
     */
    public static function help(): array
    {
        return ['taxonomy-and-lists', 'lists'];
    }

    protected array $translated = ['name'];
    protected array $editable = ['type', 'parent_id', 'key', 'name', 'reference_locale', 'sort_order', 'active'];

    /**
     * @inheritDoc
     */
    protected function title(): string
    {
        return __('Lists');
    }

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('List entry');
    }

    /**
     * @inheritDoc
     */
    protected function listQuery(): SelectQuery
    {
        $query = $this->table()->find()->contain(['ParentLookups']);
        // Each strategy followed by its methods.
        $query->orderByAsc('Lookups.type')
            ->orderByAsc($query->expr('COALESCE(ParentLookups.sort_order, Lookups.sort_order)'))
            ->orderByAsc($query->expr('CASE WHEN Lookups.parent_id IS NULL THEN 0 ELSE 1 END'))
            ->orderByAsc('Lookups.sort_order');
        $type = $this->request->getQuery('type');
        if (is_string($type) && isset(LookupsTable::DEPTH[$type])) {
            $query->where(['Lookups.type' => $type]);
        }

        return $query;
    }

    /**
     * @inheritDoc
     */
    protected function columns(): array
    {
        return [
            'type' => [__('List'), 'lookupType'],
            'parent_lookup.name' => [__('Under'), 'text'],
            'name' => [__('Name'), 'translated'],
            'key' => [__('Key'), 'code'],
            'active' => [__('Active'), 'bool'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function controls(EntityInterface $entity): array
    {
        $type = $entity->get('type') ?? $this->request->getQuery('type') ?? LookupsTable::LEARNING_STRATEGY;
        $parents = $this->table()->find('list')
            ->where(['type' => LookupsTable::LEARNING_STRATEGY, 'parent_id IS' => null])
            ->orderBy(['sort_order' => 'ASC'])
            ->toArray();

        return [
            'type' => ['label' => __('List'), 'options' => LookupsTable::typeOptions(), 'default' => $type],
            'parent_id' => ['label' => __('Under (methods belong to a learning strategy)'), 'options' => $parents, 'empty' => __('(top level)')],
            'key' => ['label' => __('Key'), 'help' => __('Stable identifier: lower-case letters, digits and hyphens.')],
            'name' => ['label' => __('Name')],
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
        // Learning activities (phase 3) refer to strategies and resources.
        return true;
    }
}
