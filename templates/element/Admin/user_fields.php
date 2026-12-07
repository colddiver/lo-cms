<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, string> $locales
 * @var array<string, string> $timezones
 */
?>
<div class="row">
    <div class="col-sm-6"><?= $this->Form->control('username', ['label' => __('Username')]) ?></div>
    <div class="col-sm-6"><?= $this->Form->control('email', ['label' => __('Email')]) ?></div>
    <div class="col-sm-6"><?= $this->Form->control('first_name', ['label' => __('First name')]) ?></div>
    <div class="col-sm-6"><?= $this->Form->control('last_name', ['label' => __('Last name')]) ?></div>
    <div class="col-sm-6"><?= $this->Form->control('locale', ['label' => __('Language'), 'options' => $locales, 'empty' => __('(as chosen in the page header)')]) ?></div>
    <div class="col-sm-6"><?= $this->Form->control('timezone', ['label' => __('Time zone'), 'options' => $timezones, 'empty' => __('(UTC)')]) ?></div>
</div>
