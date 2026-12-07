<?php
/**
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\Document> $usedBy
 */
?>
<section class="mb-4">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Included in')) ?></h2>
    <?php if (!$usedBy) : ?>
        <p class="small text-body-secondary"><?= h(__('No learning object includes it yet.')) ?></p>
    <?php else : ?>
        <ul>
            <?php foreach ($usedBy as $object) : ?>
                <li><?= $this->Html->link((string)$object->title, ['controller' => 'LearningObjects', 'action' => 'view', $object->id]) ?>
                    <?php if (!$object->active) : ?><span class="badge text-bg-secondary"><?= h(__('Retired')) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
