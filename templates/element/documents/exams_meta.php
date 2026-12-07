<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 */
$competencies = (array)$document->get('competencies');
?>
<section class="mb-4">
    <h2 class="h6 text-body-secondary"><?= h(__('Assesses')) ?></h2>
    <?php if (!$competencies) : ?>
        <p class="small text-body-secondary"><?= h(__('No sub-competency chosen yet.')) ?></p>
    <?php else : ?>
        <ul class="small">
            <?php foreach ($competencies as $competency) : ?>
                <li><?= $this->Competency->link($competency) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
