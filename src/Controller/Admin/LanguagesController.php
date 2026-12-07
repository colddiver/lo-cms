<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use Cake\Datasource\EntityInterface;

/**
 * Languages the application accepts. A new language also needs its message
 * catalogue (resources/locales/<locale>/default.po).
 */
class LanguagesController extends CrudController
{
    protected string $tableName = 'Languages';

    /**
     * @inheritDoc
     */
    public static function help(): array
    {
        return ['languages-and-translations', 'adding-a-language'];
    }

    protected array $editable = ['locale', 'name', 'is_default', 'active', 'sort_order'];

    /**
     * @inheritDoc
     */
    protected function title(): string
    {
        return __('Languages');
    }

    /**
     * @inheritDoc
     */
    protected function singular(): string
    {
        return __('Language');
    }

    /**
     * @inheritDoc
     */
    protected function columns(): array
    {
        return [
            'locale' => [__('Locale'), 'code'],
            'name' => [__('Name'), 'text'],
            'is_default' => [__('Default'), 'bool'],
            'active' => [__('Active'), 'bool'],
            'sort_order' => [__('Order'), 'number'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function controls(EntityInterface $entity): array
    {
        return [
            'locale' => ['label' => __('Locale'), 'help' => __('Such as en_CA or fr_CA. The interface needs a message catalogue for it.')],
            'name' => ['label' => __('Name'), 'help' => __('In the language itself, such as Français.')],
            'is_default' => ['label' => __('Default language'), 'type' => 'checkbox'],
            'active' => ['label' => __('Active'), 'type' => 'checkbox'],
            'sort_order' => ['label' => __('Order'), 'type' => 'number'],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function inUse(EntityInterface $entity): bool
    {
        // Content may exist in this language: retire rather than delete.
        return true;
    }
}
