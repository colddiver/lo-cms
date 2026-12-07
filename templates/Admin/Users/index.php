<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\User> $users
 * @var array<string, string> $roles
 */
$this->assign('title', __('Users'));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0"><?= h(__('Users')) ?> <?= $this->Ui->helpLink('users-roles-and-units') ?></h1>
    <?= $this->Html->link('<i class="bi bi-person-plus" aria-hidden="true"></i> ' . h(__('Invite a user')), ['action' => 'add'], ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="table-responsive">
<table class="table table-hover align-middle">
    <thead><tr>
        <th scope="col"><?= h(__('Username')) ?></th>
        <th scope="col"><?= h(__('Name')) ?></th>
        <th scope="col"><?= h(__('Role')) ?></th>
        <th scope="col"><?= h(__('Units')) ?></th>
        <th scope="col"><?= h(__('Two-factor')) ?></th>
        <th scope="col"><?= h(__('Active')) ?></th>
        <th scope="col"><?= h(__('Last sign-in')) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($users as $user) : ?>
        <tr class="<?= $user->active ? '' : 'text-body-secondary' ?>">
            <td><?= $this->Html->link($user->username, ['action' => 'edit', $user->id]) ?><?= $user->is_superuser ? ' <span class="badge text-bg-dark">' . h(__('superuser')) . '</span>' : '' ?></td>
            <td><?= h(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''))) ?></td>
            <td><?= h($roles[$user->role] ?? (string)$user->role) ?></td>
            <td><?= h(implode(', ', array_map(fn($m) => (string)($m->unit->name ?? ''), $user->unit_memberships ?? []))) ?></td>
            <td><?= $this->Ui->yesNo((bool)$user->get('secret_verified')) ?></td>
            <td><?= $this->Ui->yesNo((bool)$user->active) ?></td>
            <td class="text-nowrap"><?= $this->Ui->dateTime($user->get('last_login')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->element('pagination') ?>
