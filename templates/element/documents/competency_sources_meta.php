<?php
/**
 * External training's provider, and the competencies a staffing process or external training gives.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var string $source
 */
$covered = (array)$document->get('covered_competencies');
?>
<?php if ($document->get('provider')) : ?>
    <dl class="row mb-3" id="provider">
        <dt class="col-sm-3"><?= h(__('Provider')) ?></dt>
        <dd class="col-sm-9"><?= h((string)$document->get('provider')) ?></dd>
    </dl>
<?php endif; ?>
<section class="mb-4" id="covered-competencies">
    <h2 class="h5 border-bottom pb-1"><?= h($source === 'StaffingProcesses' ? __('Competencies a new hire brings') : __('Competencies it gives')) ?> <?= $this->Ui->helpLink('external-training-and-staffing', 'competencies') ?></h2>
    <?php if (!$covered) : ?>
        <p class="small text-body-secondary"><?= h(__('No competencies yet.')) ?></p>
    <?php else : ?>
        <ul class="small">
            <?php foreach ($covered as $row) : ?>
                <?php if ($row->competency === null) {
                    continue;
                } ?>
                <li><?= $this->Access->signedIn() ? $this->Competency->link($row->competency) : $this->Competency->text($row->competency) ?> <?= $this->Competency->environment($row->performance_environment) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
