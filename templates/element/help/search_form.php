<?php
/**
 * The manual's search: a plain GET to the contents page, so a search can be bookmarked or sent.
 *
 * @var \App\View\AppView $this
 * @var string|null $query
 * @var string|null $id
 */
$id ??= 'help-q';
?>
<form method="get" action="<?= h($this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'Help', 'action' => 'index'])) ?>" role="search">
    <label for="<?= h($id) ?>" class="form-label"><?= h(__('Search the help')) ?></label>
    <div class="input-group">
        <input type="search" id="<?= h($id) ?>" name="q" value="<?= h((string)($query ?? '')) ?>" class="form-control">
        <button type="submit" class="btn btn-outline-secondary">
            <i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden"><?= h(__('Search')) ?></span>
        </button>
    </div>
</form>
