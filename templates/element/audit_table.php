<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\AuditLog> $logs
 */
$actions = ['create' => __('created'), 'update' => __('updated'), 'delete' => __('deleted')];
?>
<div class="table-responsive">
<table class="table table-sm align-middle">
    <thead><tr>
        <th scope="col"><?= h(__('When')) ?></th>
        <th scope="col"><?= h(__('Who')) ?></th>
        <th scope="col"><?= h(__('What')) ?></th>
        <th scope="col"><?= h(__('Fields')) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($logs as $log) : ?>
        <?php $changes = json_decode((string)$log->get('changes'), true) ?: []; ?>
        <tr>
            <td class="text-nowrap"><?= $this->Html->link($this->Ui->dateTime($log->get('created')), ['prefix' => 'Admin', 'controller' => 'AuditLogs', 'action' => 'view', $log->get('id')]) ?></td>
            <td><?= h($log->get('user')?->get('username') ?? __('system')) ?></td>
            <td><?= h(__('{0} #{1} {2}', $log->get('source'), $log->get('foreign_key'), $actions[$log->get('action')] ?? $log->get('action'))) ?></td>
            <td class="small text-body-secondary"><?= h(implode(', ', array_slice(array_keys($changes), 0, 6))) ?><?= count($changes) > 6 ? '…' : '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
