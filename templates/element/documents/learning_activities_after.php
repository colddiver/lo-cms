<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 */
$links = (array)$document->get('learning_activity_objects');
?>
<section class="mb-4">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Learning objects covered')) ?></h2>
    <?php if (!$links) : ?>
        <p class="small text-body-secondary"><?= h(__('None yet.')) ?></p>
    <?php else : ?>
        <ol>
            <?php foreach ($links as $link) : ?>
                <?php $object = $link->get('learning_object'); ?>
                <?php if ($object === null) {
                    continue;
                } ?>
                <li><?= $this->Html->link((string)$object->get('title'), ['controller' => 'LearningObjects', 'action' => 'view', $object->get('id')]) ?>
                    <span class="small text-body-secondary"><?= h((string)$object->get('competency')?->text) ?></span></li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</section>
