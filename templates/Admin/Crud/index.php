<?php
/**
 * Generic list for the administration of simple lists.
 *
 * @var \App\View\AppView $this
 * @var iterable<\Cake\Datasource\EntityInterface> $rows
 * @var string $title
 * @var string $singular
 * @var array<string, array{0: string, 1: string}> $columns
 */
use App\Controller\Admin\VerbsController;
use App\Model\Table\LookupsTable;
use Cake\Utility\Hash;

$this->assign('title', $title);
$complexity = VerbsController::complexityOptions();
$lookupTypes = LookupsTable::typeOptions();
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0"><?= h($title) ?> <?= $this->Ui->helpLink(...$help) ?></h1>
    <?= $this->Html->link('<i class="bi bi-plus-lg" aria-hidden="true"></i> ' . h(__('Add')), ['action' => 'add', '?' => $this->getRequest()->getQueryParams()], ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<?= $this->element('Admin/filters') ?>
<div class="table-responsive">
<table class="table table-hover align-middle">
    <thead>
    <tr>
        <?php foreach ($columns as [$label]) : ?>
            <th scope="col"><?= h($label) ?></th>
        <?php endforeach; ?>
        <th scope="col" class="table-actions"><span class="visually-hidden"><?= h(__('Actions')) ?></span></th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row) : ?>
        <tr class="<?= $row->has('active') && !$row->get('active') ? 'text-body-secondary' : '' ?>">
            <?php foreach ($columns as $field => [$label, $type]) : ?>
                <?php $value = str_contains($field, '.') ? Hash::get($row->toArray(), $field) : $row->get($field); ?>
                <td>
                    <?php
                    echo match ($type) {
                        'translated' => $this->Ui->text($row, $field),
                        'bool' => $this->Ui->yesNo((bool)$value),
                        'code' => '<code>' . h((string)$value) . '</code>',
                        'number' => $value === null ? '' : $this->Number->format($value),
                        'complexity' => h($complexity[(string)$value] ?? ''),
                        'lookupType' => h($lookupTypes[(string)$value] ?? (string)$value),
                        default => h((string)$value),
                    };
                    ?>
                </td>
            <?php endforeach; ?>
            <td class="table-actions">
                <?= $this->Html->link('<i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Edit')) . '</span>', ['action' => 'edit', $row->get('id')], ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false, 'title' => __('Edit')]) ?>
                <?= $this->Form->postLink('<i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Delete')) . '</span>', ['action' => 'delete', $row->get('id')], ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false, 'title' => __('Delete'), 'confirm' => __('Delete this {0}? A record in use is retired instead.', mb_strtolower($singular))]) ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->element('pagination') ?>
