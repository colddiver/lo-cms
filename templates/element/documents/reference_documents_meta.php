<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var list<string> $competencyPath
 */
?>
<?php if ($competencyPath) : ?>
    <p class="small"><span class="text-body-secondary"><?= h(__('Competency')) ?>:</span>
        <?= $this->Html->link(implode(' › ', $competencyPath), ['controller' => 'Competencies', 'action' => 'view', $document->get('competency_id')]) ?></p>
<?php endif; ?>
