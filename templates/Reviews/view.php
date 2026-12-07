<?php
/**
 * One review: the document, what changed since its approved revision (field by field, word by
 * word), the thread, and the steps the person may take.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Review $review
 * @var array{current: int|null, approved: \App\Model\Entity\Review|null, open: \App\Model\Entity\Review|null, latest: \App\Model\Entity\Review|null} $state
 * @var int|null $from
 * @var int $to
 * @var array<string, array{from: mixed, to: mixed, changed: bool}> $changes
 * @var string $title
 * @var string $controller
 * @var string $typeName
 * @var bool $mayDecide
 * @var bool $mayComment
 * @var array<string, string> $statusNames
 * @var list<\App\Model\Entity\ReviewComment> $thread
 */
use App\I18n\Locales;
use App\Service\Assistant\Proposals;
use App\Service\Content\WordDiff;
use App\Service\Reviews\Reviews;

$this->assign('title', __('Review: {0}', $title));
$labels = Proposals::fieldLabels();
$locales = Locales::active();
$fieldName = function (string $key) use ($labels, $locales): string {
    $parts = explode('.', $key);
    if ($parts[0] === '_translations' && count($parts) === 3) {
        return ($labels[$parts[2]] ?? $parts[2]) . ' · ' . ($locales[$parts[1]] ?? $parts[1]);
    }

    return count($parts) === 1 ? ($labels[$key] ?? $key) : $key;
};
$show = fn($value) => $value === null ? '' : (is_bool($value) ? ($value ? __('Yes') : __('No')) : (string)$value);
$kinds = [
    Reviews::REQUESTED => __('asked for a review'),
    Reviews::APPROVED => __('approved'),
    Reviews::CHANGES => __('asked for changes'),
    Reviews::WITHDRAWN => __('withdrew the request'),
    Reviews::COMMENT => __('commented'),
];
$open = $review->status === Reviews::REQUESTED;
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Reviews'), ['action' => 'index']) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h($title) ?></li>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h3 mb-1"><?= h(__('Review: {0}', $title)) ?> <?= $this->Ui->helpLink('reviewing-courseware') ?></h1>
        <div class="text-body-secondary small">
            <?= h($typeName) ?> ·
            <?= $this->Html->link(__('Open the document'), ['controller' => $controller, 'action' => 'view', $review->foreign_key]) ?> ·
            <?= $this->Html->link(__('History'), ['controller' => $controller, 'action' => 'revisions', $review->foreign_key]) ?>
        </div>
    </div>
    <span class="badge fs-6 <?= $review->status === Reviews::APPROVED ? 'text-bg-success' : ($open ? 'text-bg-primary' : 'text-bg-light border') ?>" id="review-status"><?= h($statusNames[$review->status] ?? $review->status) ?></span>
</div>

<section class="mb-4" id="changes">
    <h2 class="h5">
        <?= h($open ? __('Revision {0}', $to) : __('Revision {0}', $review->revision_number)) ?>
    </h2>
    <?php if ($from === null) : ?>
        <p class="text-body-secondary"><?= h(__('It has never been approved: read the whole document.')) ?></p>
    <?php elseif ($from === $to) : ?>
        <p class="text-body-secondary"><?= h(__('No changes since the approved revision.')) ?></p>
    <?php else : ?>
        <p class="text-body-secondary"><?= h(__('What changed since the approved revision {0}. Struck out: removed. Underlined: added.', $from)) ?>
            <?= $this->Html->link(__('All fields'), ['controller' => $controller, 'action' => 'compare', $review->foreign_key, '?' => ['from' => $from, 'to' => $to]]) ?></p>
        <?php foreach ($changes as $key => $change) : ?>
            <h3 class="h6 mt-3"><?= h($fieldName((string)$key)) ?></h3>
            <div class="border rounded p-2 diff"><?= WordDiff::html($show($change['from']), $show($change['to'])) ?></div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php if ($mayDecide) : ?>
    <section class="card mb-4" id="decide">
        <div class="card-body">
            <h2 class="h5"><?= h(__('Your decision')) ?></h2>
            <?= $this->Form->create(null, ['url' => ['action' => 'decide', $review->id]]) ?>
                <?= $this->Form->hidden('revision', ['value' => $to]) ?>
                <?= $this->Form->control('comment', ['type' => 'textarea', 'rows' => 3, 'label' => __('Comment (needed to ask for changes)'), 'class' => 'form-control']) ?>
                <div class="d-flex gap-2 mt-2">
                    <button type="submit" name="decision" value="<?= h(Reviews::APPROVED) ?>" class="btn btn-success"><i class="bi bi-check-lg" aria-hidden="true"></i> <?= h(__('Approve revision {0}', $to)) ?></button>
                    <button type="submit" name="decision" value="<?= h(Reviews::CHANGES) ?>" class="btn btn-outline-danger"><?= h(__('Ask for changes')) ?></button>
                </div>
            <?= $this->Form->end() ?>
        </div>
    </section>
<?php elseif ($open) : ?>
    <p class="text-body-secondary small"><?= h(__('Another instructor of the document\'s units, or a publisher, who has not edited it since its last approval decides this review.')) ?></p>
<?php endif; ?>

<section id="thread">
    <h2 class="h5"><?= h(__('Thread')) ?></h2>
    <ol class="list-unstyled">
        <?php foreach ($thread as $entry) : ?>
            <li class="border-start border-3 ps-2 mb-3 <?= $entry->kind === Reviews::APPROVED ? 'border-success' : ($entry->kind === Reviews::CHANGES ? 'border-danger' : '') ?>">
                <div class="small text-body-secondary">
                    <span class="fw-semibold"><?= h((string)$entry->get('user')?->get('username')) ?></span>
                    <?= h($kinds[$entry->kind] ?? $entry->kind) ?> ·
                    <?= h($this->Ui->dateTime($entry->created)) ?>
                    <?php if ($entry->revision_number !== null) : ?>· <?= h(__('revision {0}', $entry->revision_number)) ?><?php endif; ?>
                </div>
                <?php if ($entry->body) : ?><div class="review-comment"><?= nl2br(h($entry->body)) ?></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($mayComment) : ?>
        <?= $this->Form->create(null, ['url' => ['action' => 'comment', $review->id], 'id' => 'comment-form']) ?>
            <?= $this->Form->control('body', ['type' => 'textarea', 'rows' => 2, 'label' => __('Comment'), 'class' => 'form-control']) ?>
            <button type="submit" class="btn btn-sm btn-outline-primary mt-2"><?= h(__('Comment')) ?></button>
        <?= $this->Form->end() ?>
    <?php endif; ?>
    <?php if ($open && $this->getRequest()->getAttribute('identity')?->getIdentifier() === $review->requested_by) : ?>
        <?= $this->Form->postButton(__('Withdraw the request'), ['action' => 'withdraw', $review->id], ['class' => 'btn btn-sm btn-outline-secondary mt-3', 'confirm' => __('Withdraw the request?')]) ?>
    <?php endif; ?>
</section>
