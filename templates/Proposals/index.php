<?php
/**
 * The person's proposals from the assistant: open ones first.
 *
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\AiProposal> $proposals
 * @var array<string, string> $statusNames
 */
use App\Service\Assistant\Proposals;

$this->assign('title', __('Proposals'));
?>
<h1 class="h3 mb-3"><?= h(__('Proposals')) ?> <?= $this->Ui->helpLink('reviewing-proposals') ?></h1>
<p class="text-body-secondary"><?= h(__('What the assistant drafted for you. Nothing is saved until you accept or edit it.')) ?></p>
<?php if (!$proposals) : ?>
    <p class="text-body-secondary"><?= h(__('No proposals yet. Ask the assistant for drafts, such as learning objects for a competency.')) ?></p>
<?php else : ?>
    <div class="list-group" id="proposals">
        <?php foreach ($proposals as $proposal) : ?>
            <?php
            $counts = array_count_values(array_map(fn($item) => $item->status, $proposal->ai_proposal_items));
            $pending = $counts[Proposals::PENDING] ?? 0;
            ?>
            <?= $this->Html->link(
                '<span class="fw-semibold">' . h($proposal->title) . '</span>'
                . '<span class="small text-body-secondary">' . h($this->Ui->dateTime($proposal->created)) . '</span>'
                . ($pending > 0
                    ? '<span class="badge text-bg-primary">' . h(__n('{0} to review', '{0} to review', $pending, $pending)) . '</span>'
                    : '<span class="badge text-bg-light border">' . h(__('Reviewed')) . '</span>'),
                ['action' => 'view', $proposal->id],
                ['escape' => false, 'class' => 'list-group-item list-group-item-action d-flex flex-wrap gap-2 align-items-center justify-content-between'],
            ) ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
