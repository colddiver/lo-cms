<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array<string, string> $roles
 * @var array<string, string> $locales
 * @var array<string, string> $timezones
 */
$this->assign('title', __('Invite a user'));
?>
<h1 class="h3 mb-3"><?= h(__('Invite a user')) ?> <?= $this->Ui->helpLink('users-roles-and-units', 'inviting') ?></h1>
<p class="text-body-secondary"><?= h(__('The user receives an email with a link to choose a password. The link is valid for seven days.')) ?></p>
<div class="col-lg-8">
<?= $this->Form->create($user) ?>
<?= $this->element('Admin/user_fields') ?>
<?= $this->Form->control('role', ['label' => __('Role'), 'options' => $roles, 'default' => 'reader']) ?>
<div class="d-flex gap-2">
    <?= $this->Form->button(__('Invite')) ?>
    <?= $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<?= $this->Form->end() ?>
</div>
