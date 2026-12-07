<?php
/**
 * Included references, shown as part of the learning object, and the activities that cover it.
 *
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\Document> $includedReferences
 * @var array<int, list<\Cake\Datasource\EntityInterface>> $referenceAttachments
 * @var list<\App\Model\Entity\Document> $usedBy
 * @var bool $signedIn
 */
?>
<?php foreach ($includedReferences as $reference) : ?>
    <?php $html = $this->Content->markdown($reference, 'content', $referenceAttachments[$reference->id] ?? []); ?>
    <?php if ($html !== '') : ?>
        <section class="mb-4 included-reference">
            <?= $html ?>
            <?php if ($signedIn) : ?>
                <p class="small text-body-secondary mb-0"><i class="bi bi-journal-text" aria-hidden="true"></i>
                    <?= $this->Html->link(__('Reference: {0}', $reference->title), ['controller' => 'References', 'action' => 'view', $reference->id], ['class' => 'link-secondary']) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php endforeach; ?>
<?php if ($usedBy) : ?>
    <section class="mb-4">
        <h2 class="h5 border-bottom pb-1"><?= h(__('Taught in')) ?></h2>
        <ul>
            <?php foreach ($usedBy as $activity) : ?>
                <li><?= $this->Html->link((string)$activity->title, ['controller' => 'LearningActivities', 'action' => 'view', $activity->id]) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
