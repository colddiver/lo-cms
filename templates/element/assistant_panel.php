<?php
/**
 * The assistant panel (webroot/js/assistant.js), on every page while the `assistant` category is
 * on. The conversation in progress follows the person from page to page (sessionStorage).
 *
 * @var \App\View\AppView $this
 */
$i18n = [
    'thinking' => __('The assistant is looking it up…'),
    'error' => __('AI assistance is not available right now. You can continue without it.'),
    'none' => __('No conversations yet.'),
    'delete' => __('Delete'),
    'confirmDelete' => __('Delete this conversation?'),
    'empty' => __('Ask about the competencies, the courseware or how to use lo-cms. The assistant reads only what you may read, and what it drafts waits for your review.'),
];
?>
<div class="offcanvas offcanvas-end assistant-panel" tabindex="-1" id="assistant" aria-labelledby="assistant-title"
     data-i18n="<?= h((string)json_encode($i18n)) ?>"
     data-urls="<?= h((string)json_encode([
        'index' => $this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'Assistant', 'action' => 'index']),
        'view' => $this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'Assistant', 'action' => 'view']),
        'ask' => $this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'Assistant', 'action' => 'ask']),
        'delete' => $this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'Assistant', 'action' => 'delete']),
     ])) ?>">
    <div class="offcanvas-header border-bottom py-2">
        <h2 class="offcanvas-title h5 mb-0" id="assistant-title">
            <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Assistant')) ?>
            <?= $this->Ui->helpLink('the-assistant') ?>
        </h2>
        <div class="ms-auto d-flex gap-1">
            <?= $this->Html->link(
                '<i class="bi bi-inbox" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Proposals')) . '</span>',
                ['prefix' => false, 'plugin' => false, 'controller' => 'Proposals', 'action' => 'index'],
                ['escape' => false, 'class' => 'btn btn-sm btn-outline-secondary', 'title' => __('Proposals')],
            ) ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-assistant-new title="<?= h(__('New conversation')) ?>">
                <i class="bi bi-plus-lg" aria-hidden="true"></i><span class="visually-hidden"><?= h(__('New conversation')) ?></span>
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-assistant-history aria-expanded="false" aria-controls="assistant-conversations" title="<?= h(__('Conversations')) ?>">
                <i class="bi bi-clock-history" aria-hidden="true"></i><span class="visually-hidden"><?= h(__('Conversations')) ?></span>
            </button>
            <button type="button" class="btn-close ms-1" data-bs-dismiss="offcanvas" aria-label="<?= h(__('Close')) ?>"></button>
        </div>
    </div>
    <div class="offcanvas-body d-flex flex-column p-0">
        <div id="assistant-conversations" class="list-group list-group-flush border-bottom d-none"></div>
        <div id="assistant-messages" class="flex-grow-1 overflow-auto p-3" aria-live="polite"></div>
        <?= $this->Form->create(null, ['id' => 'assistant-form', 'class' => 'border-top p-2', 'url' => ['prefix' => false, 'plugin' => false, 'controller' => 'Assistant', 'action' => 'ask']]) ?>
            <label for="assistant-message" class="visually-hidden"><?= h(__('Message')) ?></label>
            <textarea id="assistant-message" name="message" class="form-control mb-2" rows="3" maxlength="4000" placeholder="<?= h(__('Ask the assistant…')) ?>"></textarea>
            <div class="d-flex align-items-center gap-2">
                <small class="text-body-secondary me-auto"><?= h(__('Answers are written by AI: check them.')) ?></small>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send" aria-hidden="true"></i> <?= h(__('Send')) ?></button>
            </div>
        <?= $this->Form->end() ?>
    </div>
</div>
