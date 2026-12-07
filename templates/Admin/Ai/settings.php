<?php
/**
 * @var \App\View\AppView $this
 * @var array<int, array<string, mixed>> $connections
 * @var array<string, array<string, mixed>> $categories
 * @var array<string, list<string>> $sendable
 * @var \App\Ai\AiSettings $resolved
 */
use App\Ai\AiSettings;

$this->assign('title', __('AI assistance'));
$types = ['' => __('(not used)'), 'anthropic' => __('Anthropic'), 'openai' => __('OpenAI-compatible (OpenRouter, local models, …)')];
$categoryNames = [
    'translation' => __('Translation'),
    'drafting' => __('Drafting'),
    'analysis' => __('Analysis'),
    'assistant' => __('Assistant'),
];
$connectionOptions = ['' => __('(from the environment, else off)'), 'off' => __('Off')];
for ($n = 1; $n <= AiSettings::MAX_CONNECTIONS; $n++) {
    $connectionOptions[(string)$n] = __('Connection {0}', $n);
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0"><?= h(__('AI assistance')) ?> <?= $this->Ui->helpLink('ai-assistance') ?></h1>
    <?= $this->Html->link(__('Run log'), ['action' => 'runs'], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<p class="text-body-secondary"><?= h(__('lo-cms works without AI. When a model is connected, it proposes; a person reviews, edits and saves. Fields left blank fall back to the server\'s environment.')) ?></p>
<?= $this->Form->create(null) ?>
<h2 class="h5 mt-4"><?= h(__('Connections')) ?></h2>
<div class="row g-3">
<?php for ($n = 1; $n <= AiSettings::MAX_CONNECTIONS; $n++) : ?>
    <?php $c = $connections[$n] ?? []; $effective = $resolved->connection($n); ?>
    <div class="col-lg-6">
        <fieldset class="border rounded p-3 h-100">
            <legend class="h6 float-none w-auto px-2"><?= h(__('Connection {0}', $n)) ?>
                <?php if ($effective) : ?><span class="badge text-bg-success"><?= h(__('active: {0}', $effective->name)) ?></span><?php endif; ?>
            </legend>
            <?= $this->Form->control("connections.{$n}.name", ['label' => __('Name'), 'value' => $c['name'] ?? '']) ?>
            <?= $this->Form->control("connections.{$n}.type", ['label' => __('Provider type'), 'options' => $types, 'value' => $c['type'] ?? '']) ?>
            <?= $this->Form->control("connections.{$n}.endpoint", ['label' => __('Endpoint'), 'value' => $c['endpoint'] ?? '', 'placeholder' => 'https://api.anthropic.com', 'help' => __('Blank for Anthropic\'s API. For OpenAI-compatible services, the base URL ending in /v1.')]) ?>
            <?= $this->Form->control("connections.{$n}.key", ['label' => __('API key'), 'type' => 'password', 'value' => '', 'autocomplete' => 'new-password', 'help' => !empty($c['key_enc']) ? __('A key is stored. Leave blank to keep it.') : __('Stored encrypted.')]) ?>
            <?php if (!empty($c['key_enc'])) : ?>
                <?= $this->Form->control("connections.{$n}.clear_key", ['label' => __('Remove the stored key'), 'type' => 'checkbox']) ?>
            <?php endif; ?>
            <?= $this->Form->control("connections.{$n}.model", ['label' => __('Default model'), 'value' => $c['model'] ?? '', 'placeholder' => 'claude-opus-5-5']) ?>
        </fieldset>
    </div>
<?php endfor; ?>
</div>

<h2 class="h5 mt-4"><?= h(__('Tasks')) ?></h2>
<div class="table-responsive">
<table class="table align-middle">
    <thead><tr>
        <th scope="col"><?= h(__('Category')) ?></th>
        <th scope="col"><?= h(__('Connection')) ?></th>
        <th scope="col"><?= h(__('Model override')) ?></th>
        <th scope="col"><?= h(__('Timeout (s)')) ?></th>
        <th scope="col"><?= h(__('Max output tokens')) ?></th>
        <th scope="col"><?= h(__('Max input characters')) ?></th>
        <th scope="col"><?= h(__('Content that may be sent')) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach (AiSettings::CATEGORIES as $category) : ?>
        <?php $row = $categories[$category] ?? []; $limits = AiSettings::LIMITS[$category]; ?>
        <tr>
            <th scope="row"><?= h($categoryNames[$category]) ?></th>
            <td><?= $this->Form->select("categories.{$category}.connection", $connectionOptions, ['value' => (string)($row['connection'] ?? '')]) ?></td>
            <td><?= $this->Form->text("categories.{$category}.model", ['value' => $row['model'] ?? '', 'class' => 'form-control']) ?></td>
            <td><?= $this->Form->number("categories.{$category}.timeout", ['value' => $row['timeout'] ?? '', 'placeholder' => $limits['timeout'], 'class' => 'form-control', 'min' => 1]) ?></td>
            <td><?= $this->Form->number("categories.{$category}.max_tokens", ['value' => $row['max_tokens'] ?? '', 'placeholder' => $limits['max_tokens'], 'class' => 'form-control', 'min' => 1]) ?></td>
            <td><?= $this->Form->number("categories.{$category}.max_input_chars", ['value' => $row['max_input_chars'] ?? '', 'placeholder' => $limits['max_input_chars'], 'class' => 'form-control', 'min' => 1]) ?></td>
            <td><?= $this->Form->select("sendable.{$category}", AiSettings::sourceLabels(), ['multiple' => 'checkbox', 'value' => $sendable[$category] ?? []]) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->Form->button(__('Save')) ?>
<?= $this->Form->end() ?>
