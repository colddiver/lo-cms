<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\AiRun> $runs
 * @var iterable<array<string, mixed>> $totals
 */
use App\Model\Table\AiRunsTable;
$this->assign('title', __('AI run log'));
?>
<h1 class="h3 mb-3"><?= h(__('AI run log')) ?> <?= $this->Ui->helpLink('ai-assistance', 'run-log') ?></h1>
<div class="row g-3 mb-4">
    <?php foreach ($totals as $total) : ?>
        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body">
            <div class="fw-semibold"><?= h($total['category']) ?></div>
            <div class="small text-body-secondary"><?= h(__('{0} calls, {1} tokens in, {2} tokens out', $this->Number->format((int)$total['calls']), $this->Number->format((int)$total['input']), $this->Number->format((int)$total['output']))) ?></div>
        </div></div></div>
    <?php endforeach; ?>
</div>
<div class="table-responsive">
<table class="table table-sm align-middle">
    <thead><tr>
        <th scope="col"><?= h(__('When')) ?></th>
        <th scope="col"><?= h(__('Who')) ?></th>
        <th scope="col"><?= h(__('Task')) ?></th>
        <th scope="col"><?= h(__('Model')) ?></th>
        <th scope="col"><?= h(__('Tokens in / out')) ?></th>
        <th scope="col"><?= h(__('Latency')) ?></th>
        <th scope="col"><?= h(__('Outcome')) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($runs as $run) : ?>
        <tr>
            <td class="text-nowrap"><?= $this->Ui->dateTime($run->get('created')) ?></td>
            <td><?= h($run->get('user')?->get('username') ?? '') ?></td>
            <td><?= h($run->get('category') . ' / ' . $run->get('task')) ?></td>
            <td><code><?= h((string)$run->get('model')) ?></code></td>
            <td><?= h(__('{0} / {1}', $this->Number->format((int)$run->get('input_tokens')), $this->Number->format((int)$run->get('output_tokens')))) ?></td>
            <td><?= $run->get('latency_ms') === null ? '' : h(__('{0} ms', $this->Number->format((int)$run->get('latency_ms')))) ?></td>
            <td>
                <span class="badge text-bg-<?= $run->get('outcome') === 'ok' ? 'success' : ($run->get('outcome') === 'off' ? 'secondary' : 'warning') ?>"><?= h(AiRunsTable::outcomeOptions()[(string)$run->get('outcome')] ?? (string)$run->get('outcome')) ?></span>
                <?php if ($run->get('error')) : ?><div class="small text-body-secondary"><?= h(mb_substr((string)$run->get('error'), 0, 200)) ?></div><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->element('pagination') ?>
