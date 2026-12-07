<?php
/**
 * A course's manuals: the ones the reader may open, and the form to generate one for whoever may.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Course $document
 * @var list<\App\Model\Entity\Publication> $publications
 * @var list<string> $releaseChoices Releases the reader may generate
 */
use App\I18n\Locales;
use App\Model\Entity\Publication;

$types = Publication::typeNames();
$releases = Publication::releaseNames();
if (!$publications && !$releaseChoices) {
    return;
}
?>
<section class="mb-4" id="publications">
    <h2 class="h5 border-bottom pb-1"><?= h(__('Publications')) ?> <?= $this->Ui->helpLink('publishing-manuals') ?></h2>
    <?php if ($releaseChoices) : ?>
        <?= $this->Form->create(null, ['url' => ['controller' => 'Publications', 'action' => 'add', $document->id], 'id' => 'publish-form', 'class' => 'row g-2 align-items-end mb-3']) ?>
            <div class="col-sm-4 col-lg-3">
                <?= $this->Form->control('type', ['label' => __('Manual'), 'options' => $types, 'id' => 'publish-type']) ?>
            </div>
            <div class="col-sm-4 col-lg-3">
                <?= $this->Form->control('release', ['label' => __('Release'), 'options' => array_intersect_key($releases, array_flip($releaseChoices)), 'id' => 'publish-release']) ?>
            </div>
            <div class="col-sm-4 col-lg-3">
                <?= $this->Form->control('locale', ['label' => __('Language'), 'options' => Locales::active(), 'default' => \Cake\I18n\I18n::getLocale(), 'id' => 'publish-locale']) ?>
            </div>
            <div class="col-lg-3">
                <?= $this->Form->button('<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' . h(__('Generate')), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
            </div>
        <?= $this->Form->end() ?>
    <?php endif; ?>
    <?php if ($publications) : ?>
        <table class="table table-sm align-middle" id="publication-list">
            <thead>
                <tr>
                    <th scope="col"><?= h(__('Manual')) ?></th>
                    <th scope="col"><?= h(__('Release')) ?></th>
                    <th scope="col"><?= h(__('Language')) ?></th>
                    <th scope="col"><?= h(__('Generated')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= h(__('Actions')) ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($publications as $publication) : ?>
                    <tr>
                        <td><?= $this->Html->link($types[$publication->type], ['controller' => 'Publications', 'action' => 'view', $publication->id]) ?>
                            <?php if ($publication->warnings) : ?>
                                <span class="badge text-bg-warning" title="<?= h(__('Warnings')) ?>"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <?= count($publication->warnings) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $publication->isDraft() ? 'text-bg-warning' : 'text-bg-success' ?>"><?= h($releases[$publication->release]) ?></span></td>
                        <td><?= h(Locales::active()[$publication->locale] ?? $publication->locale) ?></td>
                        <td class="small"><?= h($this->Ui->dateTime($publication->created)) ?></td>
                        <td class="text-end"><?= $this->Html->link('<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> PDF', ['controller' => 'Publications', 'action' => 'download', $publication->id], ['escape' => false, 'class' => 'btn btn-sm btn-outline-secondary py-0']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else : ?>
        <p class="small text-body-secondary mb-0"><?= h(__('No manual generated yet.')) ?></p>
    <?php endif; ?>
</section>
