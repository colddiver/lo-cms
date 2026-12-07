<?php
/**
 * One proposal from the assistant, item by item: what is proposed (a new learning object's texts,
 * or a change shown word by word against the document as it is), then accept, edit in the
 * record's own form, or discard.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\AiProposal $proposal
 * @var list<array{item: \App\Model\Entity\AiProposalItem, payload: array<string, mixed>, document: \App\Model\Entity\Document|null, changed: bool, current: array<string, string>}> $items
 * @var array<int, string> $paths
 * @var array<int, \App\Model\Entity\Competency> $competencies
 * @var array<int|string, string> $unitOptions
 * @var array<string, array{0: string, 1: string}> $typeNames
 * @var array<string, string> $controllers
 * @var array<string, string> $fieldLabels
 * @var array<string, string> $statusNames
 */
use App\Service\Assistant\Proposals;
use App\Service\Content\Markdown;
use App\Service\Content\WordDiff;

$this->assign('title', $proposal->title);
$markdown = new Markdown(null, 3);
$pending = count(array_filter($items, fn($entry) => $entry['item']->status === Proposals::PENDING));
$label = fn(string $field) => $fieldLabels[$field] ?? ucfirst(str_replace('_', ' ', $field));
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Proposals'), ['action' => 'index']) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h($proposal->title) ?></li>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h3 mb-1"><?= h($proposal->title) ?> <?= $this->Ui->helpLink('reviewing-proposals') ?></h1>
        <div class="text-body-secondary small">
            <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Proposed by the assistant on {0}', $this->Ui->dateTime($proposal->created))) ?>
            · <?= h(__n('{0} item to review', '{0} items to review', $pending, $pending)) ?>
        </div>
    </div>
    <?php if ($pending > 0) : ?>
        <?= $this->Form->postButton(__('Discard the rest'), ['action' => 'discardRest', $proposal->id], [
            'class' => 'btn btn-sm btn-outline-secondary',
            'confirm' => __('Discard every item still to review?'),
        ]) ?>
    <?php endif; ?>
</div>

<?php foreach ($items as $n => $entry) : ?>
    <?php
    $item = $entry['item'];
    $payload = $entry['payload'];
    $controller = $controllers[$item->record_source] ?? null;
    $typeName = $typeNames[$item->record_source][0] ?? $item->record_source;
    $isPending = $item->status === Proposals::PENDING;
    ?>
    <section class="card mb-3 proposal-item" id="item-<?= (int)$item->id ?>" data-status="<?= h($item->status) ?>">
        <div class="card-header d-flex flex-wrap gap-2 align-items-center">
            <span class="text-body-secondary"><?= $n + 1 ?>.</span>
            <?php if ($item->action === Proposals::CREATE) : ?>
                <h2 class="h6 mb-0"><?= h(__('New learning object: {0}', (string)($payload['title'] ?? ''))) ?></h2>
            <?php else : ?>
                <h2 class="h6 mb-0">
                    <?= h(__('Change:')) ?>
                    <?= $entry['document'] !== null
                        ? $this->Html->link((string)$entry['document']->get('title'), ['controller' => $controller, 'action' => 'view', $item->record_id])
                        : h(__('a document that no longer exists')) ?>
                    <span class="small text-body-secondary">(<?= h($typeName) ?>)</span>
                </h2>
            <?php endif; ?>
            <span class="ms-auto badge <?= $isPending ? 'text-bg-primary' : 'text-bg-light border' ?>"><?= h($statusNames[$item->status] ?? $item->status) ?></span>
        </div>
        <div class="card-body">
            <?php if ($item->note) : ?>
                <p class="small text-body-secondary"><?= h(__('Why: {0}', $item->note)) ?></p>
            <?php endif; ?>
            <?php if ($item->action === Proposals::CREATE) : ?>
                <?php $competencyId = (int)($payload['competency_id'] ?? 0); ?>
                <p class="mb-2">
                    <span class="fw-semibold"><?= h(__('Sub-competency')) ?>:</span>
                    <?= h(isset($competencies[$competencyId]) ? $competencies[$competencyId]->text : '#' . $competencyId) ?>
                    <?php if (isset($paths[$competencyId])) : ?><span class="small text-body-secondary d-block"><?= h($paths[$competencyId]) ?></span><?php endif; ?>
                </p>
                <?php foreach (Proposals::OBJECT_FIELDS as $field) : ?>
                    <?php if ($field === 'title' || empty($payload[$field])) : ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <h3 class="h6 mt-3"><?= h($label($field)) ?></h3>
                    <div class="border rounded p-2 proposal-text"><?= $markdown->render((string)$payload[$field]) ?></div>
                <?php endforeach; ?>
            <?php else : ?>
                <?php if ($entry['changed']) : ?>
                    <div class="alert alert-warning py-2 small"><?= h(__('The document has changed since this was proposed. Edit the proposal to see both.')) ?></div>
                <?php endif; ?>
                <?php foreach ($payload as $field => $value) : ?>
                    <h3 class="h6 mt-2"><?= h($label((string)$field)) ?></h3>
                    <?php if ($isPending && $entry['document'] !== null) : ?>
                        <div class="border rounded p-2 diff"><?= WordDiff::html($entry['current'][$field] ?? '', (string)$value) ?></div>
                    <?php else : ?>
                        <div class="border rounded p-2 proposal-text"><?= $markdown->render((string)$value) ?></div>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($isPending) : ?>
                    <p class="small text-body-secondary mt-2 mb-0"><?= h(__('Struck out: removed. Underlined: added. Translations of the changed fields will be marked as needing review.')) ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
            <?php if ($isPending) : ?>
                <?= $this->Form->create(null, ['url' => ['action' => 'accept', $item->id], 'class' => 'd-flex gap-2 align-items-center m-0']) ?>
                    <?php if ($item->action === Proposals::CREATE && count($unitOptions) > 1) : ?>
                        <?= $this->Form->control('unit_id', [
                            'label' => ['text' => __('Unit'), 'class' => 'visually-hidden'],
                            'options' => $unitOptions,
                            'empty' => __('Unit…'),
                            'class' => 'form-select form-select-sm',
                            'templates' => ['inputContainer' => '{{content}}'],
                            'id' => 'unit-' . $item->id,
                        ]) ?>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i> <?= h(__('Accept')) ?></button>
                <?= $this->Form->end() ?>
                <?= $this->Html->link('<i class="bi bi-pencil" aria-hidden="true"></i> ' . h(__('Edit')), ['action' => 'edit', $item->id], ['class' => 'btn btn-sm btn-outline-primary', 'escape' => false]) ?>
                <?= $this->Form->postButton('<i class="bi bi-x-lg" aria-hidden="true"></i> ' . h(__('Discard')), ['action' => 'discard', $item->id], [
                    'class' => 'btn btn-sm btn-outline-secondary',
                    'escapeTitle' => false,
                ]) ?>
            <?php else : ?>
                <span class="small text-body-secondary">
                    <?= h(__('{0} by {1}, {2}', $statusNames[$item->status] ?? $item->status, (string)$item->get('decider')?->get('username'), $this->Ui->dateTime($item->decided))) ?>
                </span>
                <?php if ($item->result_id !== null && $controller !== null) : ?>
                    <?= $this->Html->link(__('Open it'), ['controller' => $controller, 'action' => 'view', $item->result_id], ['class' => 'small']) ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
