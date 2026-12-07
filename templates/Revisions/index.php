<?php
/**
 * A versioned record's history.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $record
 * @var string $recordTitle
 * @var iterable<\App\Model\Entity\Revision> $revisions
 * @var bool $canRestore
 */
$this->assign('title', __('History: {0}', $recordTitle));
$list = is_array($revisions) ? $revisions : iterator_to_array($revisions);
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link($recordTitle, ['action' => 'view', $record->get('id')]) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h(__('History')) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h(__('History')) ?> <?= $this->Ui->helpLink('revisions-drafts-and-locks', 'revisions') ?></h1>
<table class="table table-sm align-middle">
    <thead>
        <tr>
            <th scope="col"><?= h(__('Revision')) ?></th>
            <th scope="col"><?= h(__('When')) ?></th>
            <th scope="col"><?= h(__('Who')) ?></th>
            <th scope="col"><?= h(__('Comment')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= h(__('Actions')) ?></span></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($list as $i => $revision) : ?>
            <tr>
                <td><?= $this->Number->format($revision->number) ?>
                    <?php if ($revision->status === 'draft') : ?><span class="badge text-bg-info"><?= h(__('Draft')) ?></span><?php endif; ?>
                    <?php if ($revision->isAiAssisted()) : ?><span class="badge text-bg-light border"><i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('AI-assisted')) ?></span><?php endif; ?>
                </td>
                <td><?= $this->Ui->dateTime($revision->created) ?></td>
                <td><?= h((string)$revision->get('author')?->get('username')) ?></td>
                <td><?= h((string)$revision->comment) ?>
                    <?php if ($revision->restored_from) : ?><span class="text-body-secondary small"><?= h(__('(restored from revision {0})', $revision->restored_from)) ?></span><?php endif; ?></td>
                <td class="text-nowrap text-end">
                    <?php if (isset($list[$i + 1])) : ?>
                        <?= $this->Html->link(__('Changes'), ['action' => 'compare', $record->get('id'), '?' => ['from' => $list[$i + 1]->number, 'to' => $revision->number]], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                    <?php endif; ?>
                    <?php if ($canRestore && $i > 0) : ?>
                        <?= $this->Form->postButton(__('Restore'), ['action' => 'restore', $record->get('id'), $revision->number], ['class' => 'btn btn-sm btn-outline-primary', 'form' => ['class' => 'd-inline'], 'confirm' => __('Restore revision {0}? The current version stays in the history.', $revision->number)]) ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
