<?php
/**
 * Reviews: what the person may review now, and what they asked for.
 *
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\Review> $toReview
 * @var list<\App\Model\Entity\Review> $requested
 * @var array<int, string> $titles
 * @var array<string, array{0: string, 1: string}> $typeNames
 * @var array<string, string> $statusNames
 */
use App\Service\Reviews\Reviews;

$this->assign('title', __('Reviews'));
$row = function ($review, string $detail) use ($titles, $typeNames, $statusNames): string {
    $badge = $review->status === Reviews::APPROVED ? 'text-bg-success' : ($review->status === Reviews::REQUESTED ? 'text-bg-primary' : 'text-bg-light border');

    return $this->Html->link(
        '<span><span class="fw-semibold">' . h($titles[$review->id] ?? '') . '</span> '
        . '<span class="small text-body-secondary">' . h($typeNames[$review->source][0] ?? $review->source) . ' · '
        . h(__('revision {0}', $review->revision_number)) . '</span>'
        . ($detail !== '' ? '<span class="d-block small text-body-secondary">' . h($detail) . '</span>' : '') . '</span>'
        . '<span class="badge ' . $badge . '">' . h($statusNames[$review->status] ?? $review->status) . '</span>',
        ['action' => 'view', $review->id],
        ['escape' => false, 'class' => 'list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2'],
    );
};
?>
<h1 class="h3 mb-3"><?= h(__('Reviews')) ?> <?= $this->Ui->helpLink('reviewing-courseware') ?></h1>

<h2 class="h5"><?= h(__('To review')) ?></h2>
<?php if (!$toReview) : ?>
    <p class="text-body-secondary"><?= h(__('Nothing waits for your review.')) ?></p>
<?php else : ?>
    <div class="list-group mb-4" id="to-review">
        <?php foreach ($toReview as $review) : ?>
            <?= $row($review, __('Asked by {0}, {1}', (string)$review->get('requester')?->get('username'), $this->Ui->dateTime($review->created))) ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h2 class="h5 mt-4"><?= h(__('Asked for by you')) ?></h2>
<?php if (!$requested) : ?>
    <p class="text-body-secondary"><?= h(__('You have not asked for a review. Ask from a document\'s page, under Review.')) ?></p>
<?php else : ?>
    <div class="list-group" id="requested">
        <?php foreach ($requested as $review) : ?>
            <?= $row($review, $this->Ui->dateTime($review->created)) ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
