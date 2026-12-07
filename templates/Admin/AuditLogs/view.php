<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\AuditLog $log
 * @var array<string, array{before: mixed, after: mixed}> $changes
 */
$this->assign('title', __('Audit entry'));
$show = fn($v) => is_scalar($v) || $v === null ? h(var_export($v, true)) : '<pre class="json mb-0">' . h((string)json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';
?>
<h1 class="h3 mb-3"><?= h(__('Audit entry')) ?> <?= $this->Ui->helpLink('audit-log') ?></h1>
<dl class="row">
    <dt class="col-sm-3"><?= h(__('When')) ?></dt><dd class="col-sm-9"><?= $this->Ui->dateTime($log->get('created')) ?></dd>
    <dt class="col-sm-3"><?= h(__('Who')) ?></dt><dd class="col-sm-9"><?= h($log->get('user')?->get('username') ?? __('system')) ?></dd>
    <dt class="col-sm-3"><?= h(__('Record')) ?></dt><dd class="col-sm-9"><?= h(__('{0} #{1}', $log->get('source'), $log->get('foreign_key'))) ?></dd>
    <dt class="col-sm-3"><?= h(__('Action')) ?></dt><dd class="col-sm-9"><?= h($log->get('action')) ?></dd>
</dl>
<table class="table table-sm">
    <thead><tr><th scope="col"><?= h(__('Field')) ?></th><th scope="col"><?= h(__('Before')) ?></th><th scope="col"><?= h(__('After')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($changes as $field => $change) : ?>
        <tr><td><code><?= h($field) ?></code></td><td><?= $show($change['before'] ?? null) ?></td><td><?= $show($change['after'] ?? null) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?= $this->Html->link(__('Back to the audit log'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
