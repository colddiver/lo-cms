<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array<string, string> $roles
 * @var array<int, string> $units
 * @var list<int> $memberUnits
 */
$this->assign('title', __('Edit user {0}', $user->username));
$isSelf = $user->id === ($this->Access->user()['id'] ?? null);
?>
<h1 class="h3 mb-3"><?= h(__('Edit user {0}', $user->username)) ?> <?= $this->Ui->helpLink('users-roles-and-units', 'roles') ?></h1>
<div class="row g-4">
<div class="col-lg-8">
<?= $this->Form->create($user) ?>
<?= $this->element('Admin/user_fields') ?>
<?= $this->Form->control('role', ['label' => __('Role'), 'options' => $roles, 'disabled' => $isSelf, 'help' => $isSelf ? __('You cannot change your own role.') : null]) ?>
<?= $this->Form->control('units', [
    'label' => __('Instructor in these units'),
    'type' => 'select',
    'multiple' => 'checkbox',
    'options' => $units,
    'value' => $memberUnits,
    'help' => __('Instructors read everything in their units and create and edit courseware there.'),
]) ?>
<?= $this->Form->control('active', ['label' => __('Active (may sign in)'), 'type' => 'checkbox']) ?>
<div class="d-flex gap-2">
    <?= $this->Form->button(__('Save')) ?>
    <?= $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<?= $this->Form->end() ?>
</div>
<div class="col-lg-4">
    <div class="card">
        <div class="card-body">
            <h2 class="h6"><?= h(__('Two-factor authentication')) ?></h2>
            <p class="small"><?= h($user->get('secret_verified') ? __('Set up.') : __('Not set up.')) ?></p>
            <?php if ($user->get('secret_verified')) : ?>
                <?= $this->Form->postLink(__('Reset two-factor authentication'), ['action' => 'resetTwoFactor', $user->id], ['class' => 'btn btn-sm btn-outline-danger', 'confirm' => __('The user will have to set up two-factor authentication again at next sign-in. Continue?')]) ?>
            <?php endif; ?>
        </div>
    </div>
</div>
</div>
