<?php
/**
 * Two revisions of a record, field by field.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $record
 * @var string $recordTitle
 * @var array<string, array{from: mixed, to: mixed, changed: bool}> $changes
 * @var int $from
 * @var int $to
 */
$this->assign('title', __('Changes: {0}', $recordTitle));
$changed = array_filter($changes, fn($c) => $c['changed']);
$show = fn($v) => $v === null ? '' : (is_bool($v) ? ($v ? __('Yes') : __('No')) : (string)$v);
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link($recordTitle, ['action' => 'view', $record->get('id')]) ?></li>
        <li class="breadcrumb-item"><?= $this->Html->link(__('History'), ['action' => 'revisions', $record->get('id')]) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h(__('Changes')) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h(__('Revision {0} compared with revision {1}', $to, $from)) ?></h1>
<?php if (!$changed) : ?>
    <p class="text-body-secondary"><?= h(__('No differences.')) ?></p>
<?php else : ?>
    <table class="table table-sm align-top">
        <thead>
            <tr>
                <th scope="col"><?= h(__('Field')) ?></th>
                <th scope="col"><?= h(__('Revision {0}', $from)) ?></th>
                <th scope="col"><?= h(__('Revision {0}', $to)) ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($changed as $field => $change) : ?>
                <tr>
                    <th scope="row"><code><?= h($field) ?></code></th>
                    <td class="text-danger-emphasis"><?= nl2br(h($show($change['from']))) ?></td>
                    <td class="text-success-emphasis"><?= nl2br(h($show($change['to']))) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
