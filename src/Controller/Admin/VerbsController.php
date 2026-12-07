<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Model\Table\VerbsTable;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;

/**
 * The verb taxonomy: cognitive (ranked), affective, psychomotor (low, medium, high).
 */
class VerbsController extends CrudController
{
    protected string $tableName = 'Verbs';

    /**
     * @inheritDoc
     */
    public static function help(): array
    {
        return ['taxonomy-and-lists', 'verbs'];
    }

    protected array $translated = ['name', 'definition'];
    protected array $editable = ['verb_domain_id', 'key', 'name', 'definition', 'rank', 'complexity', 'reference_locale', 'sort_order', 'active'];

    /**
     * @inheritDoc
     */
    protected function title(): string
    {
        return __('Verbs');
    }

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Verb');
    }

    /**
     * @inheritDoc
     */
    protected function listQuery(): SelectQuery
    {
        $query = $this->table()->find()
            ->contain(['VerbDomains'])
            ->orderBy(['VerbDomains.sort_order' => 'ASC', 'Verbs.rank' => 'ASC', 'Verbs.sort_order' => 'ASC']);
        $domain = $this->request->getQuery('domain');
        if (is_string($domain) && $domain !== '') {
            $query->where(['VerbDomains.key' => $domain]);
        }

        return $query;
    }

    /**
     * @inheritDoc
     */
    protected function columns(): array
    {
        return [
            'verb_domain.name' => [__('Domain'), 'text'],
            'name' => [__('Verb'), 'translated'],
            'rank' => [__('Rank'), 'number'],
            'complexity' => [__('Complexity'), 'complexity'],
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
            'verb_domain_id' => [
                'label' => __('Domain'),
                'options' => $this->fetchTable('VerbDomains')->find('list')->orderBy(['sort_order' => 'ASC'])->toArray(),
            ],
            'key' => ['label' => __('Key'), 'help' => __('Domain letter, hyphen, verb: c-discuss, a-value, p-operate.')],
            'name' => ['label' => __('Verb')],
            'definition' => ['label' => __('Definition'), 'type' => 'textarea', 'rows' => 3],
            'rank' => ['label' => __('Rank (cognitive verbs, 1 to 6)'), 'type' => 'number', 'min' => 1, 'max' => 6, 'empty' => true],
            'complexity' => ['label' => __('Complexity (psychomotor verbs)'), 'options' => self::complexityOptions(), 'empty' => __('(none)')],
            'reference_locale' => ['label' => __('Reference language'), 'options' => $this->localeOptions()],
            'sort_order' => ['label' => __('Order'), 'type' => 'number'],
            'active' => ['label' => __('Active'), 'type' => 'checkbox'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function complexityOptions(): array
    {
        return array_combine(VerbsTable::COMPLEXITIES, [__('Low'), __('Medium'), __('High')]);
    }

    /**
     * @inheritDoc
     */
    protected function inUse(EntityInterface $entity): bool
    {
        // Sub-competencies (phase 2) use verbs: retire rather than delete.
        return true;
    }
}
