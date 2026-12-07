<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;

/**
 * The glossary: the organization's terms and their translations, sent with every AI translation.
 */
class GlossaryTermsController extends CrudController
{
    protected string $tableName = 'GlossaryTerms';

    protected array $translated = ['term'];
    protected array $editable = ['key', 'term', 'notes', 'reference_locale'];

    /**
     * @inheritDoc
     */
    public static function help(): array
    {
        return ['translating-content', 'glossary'];
    }

    /**
     * @inheritDoc
     */
    protected function title(): string
    {
        return __('Glossary');
    }

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Glossary term');
    }

    /**
     * @inheritDoc
     */
    protected function listQuery(): SelectQuery
    {
        return $this->table()->find()->orderByAsc('GlossaryTerms.term');
    }

    /**
     * @inheritDoc
     */
    protected function columns(): array
    {
        return [
            'term' => [__('Term'), 'translated'],
            'key' => [__('Key'), 'code'],
            'notes' => [__('Notes'), 'text'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function controls(EntityInterface $entity): array
    {
        return [
            'term' => ['label' => __('Term')],
            'notes' => ['label' => __('Notes'), 'type' => 'textarea', 'rows' => 2, 'help' => __('When to use it, or what to avoid. Not sent to the model.')],
            'reference_locale' => ['label' => __('Reference language'), 'options' => $this->localeOptions()],
            'key' => ['label' => __('Key'), 'required' => false, 'help' => __('Stable identifier. Leave blank to generate one.')],
        ];
    }
}
