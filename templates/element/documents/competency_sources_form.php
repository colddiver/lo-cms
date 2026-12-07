<?php
/**
 * External training's provider.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var string $source
 */
if ($source !== 'ExternalTrainings') {
    return;
}
?>
<div class="row g-3">
    <div class="col-lg-6"><?= $this->Form->control('provider', [
        'label' => __('Provider'),
        'maxlength' => 255,
        'required' => false,
        'id' => 'provider',
        'help' => __('Who gives the training: a school, a professional body, a manufacturer.'),
    ]) ?></div>
</div>
