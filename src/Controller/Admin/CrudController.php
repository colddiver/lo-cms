<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\I18n\Locales;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;

/**
 * Administration of a simple list (units, languages, verbs, environments,
 * lookups): index, add, edit, delete, with the record's translations edited
 * side by side and an edit lock while the form is open.
 *
 * Subclasses describe their table, columns and form; the generic templates
 * in templates/Admin/Crud render them.
 */
abstract class CrudController extends AppController
{
    /**
     * Table alias.
     */
    protected string $tableName;

    /**
     * Translated fields (empty when the table is not translatable).
     *
     * @var list<string>
     */
    protected array $translated = [];

    /**
     * Fields an administrator may set.
     *
     * @var list<string>
     */
    protected array $editable = [];

    /**
     * Title of the list, in the current locale.
     *
     * @return string
     */
    abstract protected function title(): string;

    /**
     * Name of one record, in the current locale.
     *
     * @return string
     */
    abstract protected function singular(): string;

    /**
     * Columns of the list: field => [label, type]. Types: text, translated, bool, code, number.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    abstract protected function columns(): array;

    /**
     * Form controls: field => FormHelper options.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity being edited
     * @return array<string, array<string, mixed>>
     */
    abstract protected function controls(EntityInterface $entity): array;

    /**
     * The help topic and section for this list: [slug, section anchor]. Checked by
     * `bin/cake help_audit`, like every `Ui->helpLink()` in a template.
     *
     * @return array{0: string, 1: string|null}
     */
    abstract public static function help(): array;

    /**
     * @return \Cake\ORM\Table
     */
    protected function table(): Table
    {
        return $this->fetchTable($this->tableName);
    }

    /**
     * Base query for the list (ordering, filters, contain).
     *
     * @return \Cake\ORM\Query\SelectQuery
     */
    protected function listQuery(): SelectQuery
    {
        $table = $this->table();
        $query = $table->find();
        if ($table->hasField('sort_order')) {
            $query->orderBy([$table->aliasField('sort_order') => 'ASC']);
        }

        return $query;
    }

    /**
     * Whether a record is used elsewhere (then it is retired, not deleted).
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return bool
     */
    protected function inUse(EntityInterface $entity): bool
    {
        return false;
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $this->set('rows', $this->paginate($this->listQuery(), ['limit' => 100, 'maxLimit' => 200]));
        $this->setCommon();
        $this->viewBuilder()->setTemplatePath('Admin/Crud');
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $table = $this->table();
        $entity = $table->newEmptyEntity();
        if ($this->request->is('post')) {
            $entity = $table->patchEntity($entity, $this->request->getData(), $this->patchOptions());
            if ($table->save($entity)) {
                $this->Flash->success(__('{0} saved.', $this->singular()));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('{0} could not be saved. Check the form.', $this->singular()));
        }

        return $this->renderForm($entity);
    }

    /**
     * @param string $id Record id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $table = $this->table();
        $entity = $this->load($id);
        /** @var \App\Model\Table\EditLocksTable $locks */
        $locks = $this->fetchTable('EditLocks');
        $userId = (string)$this->request->getAttribute('identity')->getIdentifier();
        $held = $locks->acquire($table->getRegistryAlias(), $id, $userId);

        if ($this->request->is(['post', 'put', 'patch'])) {
            if ($held !== null) {
                $this->Flash->error(__('{0} is editing this record. Your changes were not saved.', $held->get('user')?->get('username') ?? __('Someone')));
            } else {
                $entity = $table->patchEntity($entity, $this->request->getData(), $this->patchOptions());
                if ($table->save($entity)) {
                    $locks->release($table->getRegistryAlias(), $id, $userId);
                    $this->Flash->success(__('{0} saved.', $this->singular()));

                    return $this->redirect(['action' => 'index']);
                }
                $this->Flash->error(__('{0} could not be saved. Check the form.', $this->singular()));
            }
        }
        $this->set('lockHeldBy', $held?->get('user')?->get('username'));

        return $this->renderForm($entity);
    }

    /**
     * Delete, or retire (active = false) when the record is in use.
     *
     * @param string $id Record id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $table = $this->table();
        $entity = $table->get($id);
        if ($this->inUse($entity)) {
            if ($table->hasField('active')) {
                $entity->set('active', false);
                $table->saveOrFail($entity);
                $this->Flash->warning(__('{0} is in use, so it was retired instead of deleted.', $this->singular()));
            } else {
                $this->Flash->error(__('{0} is in use and cannot be deleted.', $this->singular()));
            }
        } elseif ($table->delete($entity)) {
            $this->Flash->success(__('{0} deleted.', $this->singular()));
        } else {
            $this->Flash->error(__('{0} could not be deleted.', $this->singular()));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param string $id Record id
     * @return \Cake\Datasource\EntityInterface
     */
    protected function load(string $id): EntityInterface
    {
        $table = $this->table();
        $query = $this->translated ? $table->find('forEditing') : $table->find();

        return $query->where([$table->aliasField('id') => $id])->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    protected function patchOptions(): array
    {
        $fields = $this->editable;
        if ($this->translated) {
            $fields[] = '_translations';
        }

        return ['fields' => $fields];
    }

    /**
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return \Cake\Http\Response|null
     */
    protected function renderForm(EntityInterface $entity): ?Response
    {
        $translationControls = [];
        foreach ($this->translated as $field) {
            $options = $this->controls($entity)[$field] ?? [];
            $translationControls[$field] = array_intersect_key($options, array_flip(['label', 'type', 'rows']));
        }
        $this->set(compact('entity', 'translationControls'));
        $this->set('controls', $this->controls($entity));
        $this->setCommon();
        $this->viewBuilder()->setTemplatePath('Admin/Crud')->setTemplate('form');

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected function localeOptions(): array
    {
        return Locales::active();
    }

    /**
     * @return void
     */
    protected function setCommon(): void
    {
        $this->set('title', $this->title());
        $this->set('singular', $this->singular());
        $this->set('columns', $this->columns());
        $this->set('translatable', $this->translated !== []);
        $this->set('tableAlias', $this->table()->getRegistryAlias());
        $this->set('help', static::help());
    }
}
