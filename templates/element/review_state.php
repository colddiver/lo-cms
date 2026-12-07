<?php
/**
 * Where a courseware document stands in review, on its page: its approved revision, changes since,
 * the open review, and (for those who may edit it) asking for a review.
 *
 * @var \App\View\AppView $this
 * @var array{current: int|null, approved: \App\Model\Entity\Review|null, open: \App\Model\Entity\Review|null, latest: \App\Model\Entity\Review|null} $state
 * @var array<string, string>|null $reviewers
 * @var string $source
 * @var int $id
 */
use App\Service\Reviews\Reviews;

$approved = $state['approved'];
$open = $state['open'];
$latest = $state['latest'];
$user = fn($entity, string $property) => (string)$entity?->get($property)?->get('username');
?>
<?php if ($approved !== null) : ?>
    <span class="badge text-bg-success"><?= h(__('Approved')) ?></span>
    <?= h(__('Revision {0}, by {1}, {2}', $approved->revision_number, $user($approved, 'decider'), $this->Ui->dateTime($approved->decided))) ?>
    <?php if ($state['current'] !== null && $state['current'] > $approved->revision_number) : ?>
        <div class="small text-warning-emphasis"><?= h(__('Changed since: revision {0} is not approved yet. Official manuals print revision {1}.', $state['current'], $approved->revision_number)) ?></div>
    <?php endif; ?>
<?php else : ?>
    <span class="badge text-bg-secondary"><?= h(__('Not yet approved')) ?></span>
<?php endif; ?>

<?php if ($open !== null) : ?>
    <div class="mt-1">
        <?= h($open->reviewer_id !== null
            ? __('Review requested by {0} from {1}.', $user($open, 'requester'), $user($open, 'reviewer'))
            : __('Review requested by {0}.', $user($open, 'requester'))) ?>
        <?= $this->Html->link(__('Open the review'), ['controller' => 'Reviews', 'action' => 'view', $open->id]) ?>
    </div>
<?php elseif ($latest !== null && $latest->status === Reviews::CHANGES) : ?>
    <div class="mt-1">
        <?= h(__('{0} asked for changes.', $user($latest, 'decider'))) ?>
        <?= $this->Html->link(__('Open the review'), ['controller' => 'Reviews', 'action' => 'view', $latest->id]) ?>
    </div>
<?php endif; ?>

<?php if ($reviewers !== null && $open === null && $state['current'] !== null && ($approved === null || $approved->revision_number !== $state['current'])) : ?>
    <details class="mt-2" id="ask-review">
        <summary><?= h(__('Ask for a review')) ?></summary>
        <?= $this->Form->create(null, ['url' => ['controller' => 'Reviews', 'action' => 'request', $source, $id], 'class' => 'mt-2']) ?>
            <?= $this->Form->control('reviewer_id', [
                'label' => __('Reviewer'),
                'options' => $reviewers,
                'empty' => __('Anyone who may review it'),
                'class' => 'form-select form-select-sm',
            ]) ?>
            <?= $this->Form->control('comment', [
                'type' => 'textarea',
                'rows' => 2,
                'label' => __('What to look at (optional)'),
                'class' => 'form-control form-control-sm',
            ]) ?>
            <button type="submit" class="btn btn-sm btn-primary mt-2"><?= h(__('Ask for a review of revision {0}', $state['current'])) ?></button>
        <?= $this->Form->end() ?>
        <?php if (!$reviewers) : ?>
            <p class="small text-body-secondary mt-1"><?= h(__('Nobody else may review it yet: it needs another instructor of its units, or a publisher.')) ?></p>
        <?php endif; ?>
    </details>
<?php endif; ?>
