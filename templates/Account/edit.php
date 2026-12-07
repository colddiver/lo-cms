<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array<string, string> $locales
 * @var array<string, string> $timezones
 * @var bool $twoFactorRequired
 */
$this->assign('title', __('My account'));
?>
<h1 class="h3 mb-4"><?= h(__('My account')) ?> <?= $this->Ui->helpLink('signing-in-and-two-factor', 'your-account') ?></h1>
<div class="row g-4">
    <div class="col-lg-7">
        <?= $this->Form->create($user) ?>
        <div class="row">
            <div class="col-sm-6"><?= $this->Form->control('first_name', ['label' => __('First name')]) ?></div>
            <div class="col-sm-6"><?= $this->Form->control('last_name', ['label' => __('Last name')]) ?></div>
        </div>
        <?= $this->Form->control('email', ['label' => __('Email')]) ?>
        <?= $this->Form->control('locale', ['label' => __('Language'), 'options' => $locales, 'empty' => __('(as chosen in the page header)')]) ?>
        <?= $this->Form->control('timezone', ['label' => __('Time zone'), 'options' => $timezones, 'empty' => __('(UTC)')]) ?>
        <?= $this->Form->button(__('Save')) ?>
        <?= $this->Form->end() ?>
    </div>
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h5"><?= h(__('Two-factor authentication')) ?></h2>
                <?php if ($user->get('secret_verified')) : ?>
                    <p><?= h(__('Two-factor authentication is set up for your account.')) ?></p>
                <?php elseif ($twoFactorRequired) : ?>
                    <p><?= h(__('Your role requires two-factor authentication. You will set it up at your next sign-in.')) ?></p>
                <?php else : ?>
                    <p><?= h(__('Two-factor authentication is optional for your role. Ask an administrator if you want to use it.')) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-body">
                <h2 class="h5"><?= h(__('Role and units')) ?></h2>
                <p class="mb-1"><?= h(\App\Policy\Roles::options()[$user->role] ?? (string)$user->role) ?></p>
                <ul class="mb-0">
                    <?php foreach ($user->unit_memberships as $membership) : ?>
                        <li><?= h(__('Instructor in {0}', $membership->unit->name ?? '')) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>
