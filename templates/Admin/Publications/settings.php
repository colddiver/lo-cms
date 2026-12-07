<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, string> $licence Locale => Markdown
 * @var array<string, string> $previews Locale => HTML
 */
use App\I18n\Locales;

$this->assign('title', __('Publications'));
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Administration'), ['controller' => 'Dashboard', 'action' => 'index']) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h(__('Publications')) ?> <?= $this->Ui->helpLink('draft-and-official-releases', 'licence-page') ?></h1>
<?= $this->Form->create(null, ['id' => 'publication-settings']) ?>
<h2 class="h5"><?= h(__('Copyright and licence page')) ?></h2>
<p class="small text-body-secondary"><?= h(__('Printed after the cover of every manual, in the manual\'s language (Markdown). Leave empty for no such page.')) ?></p>
<div class="row g-3 mb-3">
    <?php foreach (Locales::active() as $locale => $name) : ?>
        <div class="col-lg-6">
            <?= $this->Form->control('licence.' . $locale, [
                'type' => 'textarea',
                'rows' => 8,
                'label' => $name,
                'value' => $licence[$locale] ?? '',
                'lang' => str_replace('_', '-', $locale),
                'id' => 'licence-' . $locale,
            ]) ?>
            <?php if (!empty($previews[$locale])) : ?>
                <div class="border rounded p-2 small mt-2 doc-text"><?= $previews[$locale] ?></div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?= $this->Form->submit(__('Save')) ?>
<?= $this->Form->end() ?>
