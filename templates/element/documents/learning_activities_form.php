<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var array<int, string> $environmentOptions
 * @var array<string, array<int, string>> $strategyOptions
 * @var array<int, string> $resourceOptions
 * @var array<int, string> $learningObjectOptions
 * @var array<int, string> $chosenObjects
 * @var list<int> $chosenOrder
 * @var bool $aiDrafting
 */
?>
<div class="row g-3">
    <div class="col-lg-6">
        <?= $this->element('documents/ordered_list', [
            'name' => 'learning_activity_objects',
            'key' => 'learning_object_id',
            'label' => __('Learning objects it covers'),
            'options' => $learningObjectOptions,
            'order' => $chosenOrder,
            'chosen' => $chosenObjects,
            'empty' => __('No learning objects yet.'),
        ]) ?>
        <div class="row g-2">
            <div class="col-sm-7"><?= $this->Form->control('performance_environment_id', ['label' => __('Environment'), 'options' => $environmentOptions, 'empty' => __('(not set)'), 'id' => 'environment-id']) ?></div>
            <div class="col-sm-5"><?= $this->Form->control('delivery_minutes', ['label' => __('Delivery time (minutes)'), 'type' => 'number', 'min' => 0, 'step' => 5, 'id' => 'delivery-minutes']) ?></div>
        </div>
        <?php if ($aiDrafting) : ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-ai-draft="activities" data-url="<?= h($this->Url->build(['action' => 'suggest'])) ?>"
                data-use="<?= h(__('Use this')) ?>" data-minutes="<?= h(__('{0} min')) ?>">
                <i class="bi bi-stars" aria-hidden="true"></i> <?= h(__('Suggest activities')) ?>
            </button>
            <?= $this->Ui->helpLink('learning-activities', 'ai-suggest') ?>
            <div class="small text-body-secondary mt-1" aria-live="polite" data-ai-draft-result></div>
            <div class="list-group small mt-2" id="activity-suggestions"></div>
        <?php endif; ?>
    </div>
    <div class="col-lg-3">
        <fieldset class="mb-3">
            <legend class="form-label fs-6"><?= h(__('Learning strategies')) ?></legend>
            <div style="max-height: 18rem; overflow-y: auto">
                <input type="hidden" name="strategies[_ids]" value="">
                <?php $chosen = array_map(fn($l) => (int)$l->get('id'), (array)$document->get('strategies')); ?>
                <?php foreach ($strategyOptions as $group => $options) : ?>
                    <div class="small fw-semibold mt-1"><?= h($group) ?></div>
                    <?php foreach ($options as $value => $text) : ?>
                        <div class="form-check small">
                            <input class="form-check-input" type="checkbox" name="strategies[_ids][]" value="<?= h((string)$value) ?>" id="strategy-<?= h((string)$value) ?>" data-lookup="strategy" <?= in_array($value, $chosen, true) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="strategy-<?= h((string)$value) ?>"><?= h($text) ?></label>
                        </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
        </fieldset>
    </div>
    <div class="col-lg-3">
        <?php $chosen = array_map(fn($l) => (int)$l->get('id'), (array)$document->get('resources')); ?>
        <fieldset class="mb-3">
            <legend class="form-label fs-6"><?= h(__('Resources')) ?></legend>
            <?php // Wrapped: the first element after Bootstrap's floated legend is the one that clears it. ?>
            <div>
                <input type="hidden" name="resources[_ids]" value="">
                <?php foreach ($resourceOptions as $value => $text) : ?>
                    <div class="form-check small">
                        <input class="form-check-input" type="checkbox" name="resources[_ids][]" value="<?= h((string)$value) ?>" id="resource-<?= h((string)$value) ?>" data-lookup="resource" <?= in_array($value, $chosen, true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="resource-<?= h((string)$value) ?>"><?= h($text) ?></label>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>
    </div>
</div>
