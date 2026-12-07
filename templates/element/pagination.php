<?php
/**
 * @var \App\View\AppView $this
 */
if (!$this->Paginator->hasPage(2)) {
    return;
}
?>
<nav aria-label="<?= h(__('Pages')) ?>">
    <ul class="pagination">
        <?= $this->Paginator->prev('‹ ' . __('previous')) ?>
        <?= $this->Paginator->numbers() ?>
        <?= $this->Paginator->next(__('next') . ' ›') ?>
    </ul>
    <p class="small text-body-secondary"><?= $this->Paginator->counter(__('Page {{page}} of {{pages}}, {{count}} in all')) ?></p>
</nav>
