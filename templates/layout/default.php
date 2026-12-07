<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, string> $activeLocales
 * @var string $currentLocale
 */
$lang = str_replace('_', '-', $currentLocale ?? 'en_CA');
$user = $this->Access->user();
?>
<!DOCTYPE html>
<html lang="<?= h($lang) ?>">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($this->fetch('title')) ?> · <?= h(__('lo-cms')) ?></title>
    <?= $this->Html->meta('icon') ?>
    <?= $this->Html->css(['/vendor/bootstrap/bootstrap.min.css', '/vendor/bootstrap-icons/bootstrap-icons.min.css', 'app']) ?>
    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
</head>
<body class="d-flex flex-column min-vh-100">
<a class="visually-hidden-focusable" href="#main"><?= h(__('Skip to content')) ?></a>
<nav class="navbar navbar-expand-xl bg-body-tertiary border-bottom">
    <div class="container">
        <?= $this->Html->link(__('lo-cms'), '/', ['class' => 'navbar-brand fw-semibold']) ?>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="<?= h(__('Menu')) ?>">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><?= $this->Html->link(__('Home'), '/', ['class' => 'nav-link']) ?></li>
                <?php if ($user) : ?>
                    <li class="nav-item"><?= $this->Html->link(__('Competencies'), ['prefix' => false, 'plugin' => false, 'controller' => 'Competencies', 'action' => 'index'], ['class' => 'nav-link']) ?></li>
                <?php endif; ?>
                <?php if ($user || $this->Access->policy()->guestsAllowed()) : ?>
                    <li class="nav-item"><?= $this->Html->link(__('Competency tables'), ['prefix' => false, 'plugin' => false, 'controller' => 'CompetencyTables', 'action' => 'index'], ['class' => 'nav-link']) ?></li>
                <?php endif; ?>
                <?php if ($user || $this->Access->policy()->guestsAllowed()) : ?>
                    <?php $courseware = fn(string $controller) => ['prefix' => false, 'plugin' => false, 'controller' => $controller, 'action' => 'index']; ?>
                    <li class="nav-item"><?= $this->Html->link(__('Courses'), $courseware('Courses'), ['class' => 'nav-link']) ?></li>
                    <li class="nav-item"><?= $this->Html->link(__('Curricula'), $courseware('Curricula'), ['class' => 'nav-link']) ?></li>
                    <li class="nav-item dropdown">
                        <button class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><?= h(__('Courseware')) ?></button>
                        <ul class="dropdown-menu">
                            <li><?= $this->Html->link(__('Learning objects'), $courseware('LearningObjects'), ['class' => 'dropdown-item']) ?></li>
                            <li><?= $this->Html->link(__('References'), $courseware('References'), ['class' => 'dropdown-item']) ?></li>
                            <?php if ($this->Access->seesInstructorDocuments()) : ?>
                                <li><?= $this->Html->link(__('Learning activities'), $courseware('LearningActivities'), ['class' => 'dropdown-item']) ?></li>
                                <li><?= $this->Html->link(__('Exams'), $courseware('Exams'), ['class' => 'dropdown-item']) ?></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><?= $this->Html->link(__('External training'), $courseware('ExternalTrainings'), ['class' => 'dropdown-item']) ?></li>
                            <li><?= $this->Html->link(__('Staffing processes'), $courseware('StaffingProcesses'), ['class' => 'dropdown-item']) ?></li>
                        </ul>
                    </li>
                <?php endif; ?>
                <?php if ($user || $this->Access->policy()->guestsAllowed()) : ?>
                    <li class="nav-item"><?= $this->Html->link('<i class="bi bi-search" aria-hidden="true"></i> <span class="d-xl-none d-xxl-inline">' . h(__('Search')) . '</span>', ['prefix' => false, 'plugin' => false, 'controller' => 'Search', 'action' => 'index'], ['class' => 'nav-link', 'escape' => false, 'title' => __('Search'), 'aria-label' => __('Search')]) ?></li>
                    <li class="nav-item"><?= $this->Html->link(__('Help'), ['prefix' => false, 'plugin' => false, 'controller' => 'Help', 'action' => 'index'], ['class' => 'nav-link']) ?></li>
                <?php endif; ?>
                <?php if (!empty($assistantOn)) : ?>
                    <li class="nav-item">
                        <button type="button" class="nav-link" data-bs-toggle="offcanvas" data-bs-target="#assistant" aria-controls="assistant" title="<?= h(__('Assistant')) ?>" aria-label="<?= h(__('Assistant')) ?>">
                            <i class="bi bi-stars" aria-hidden="true"></i> <span class="d-xl-none d-xxl-inline"><?= h(__('Assistant')) ?></span>
                        </button>
                    </li>
                <?php endif; ?>
                <?php if ($this->Access->isAdmin()) : ?>
                    <li class="nav-item"><?= $this->Html->link(__('Administration'), ['prefix' => 'Admin', 'plugin' => false, 'controller' => 'Dashboard', 'action' => 'index'], ['class' => 'nav-link']) ?></li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <?php $languageName = (string)($activeLocales[$currentLocale] ?? $currentLocale); ?>
                    <?php /* Between the xl and xxl widths, icons only: the menu would not fit beside the links. */ ?>
                    <button class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="<?= h($languageName) ?>">
                        <i class="bi bi-translate" aria-hidden="true"></i>
                        <span class="visually-hidden"><?= h(__('Language')) ?>: <?= h($languageName) ?></span>
                        <span class="d-xl-none d-xxl-inline" aria-hidden="true"><?= h($languageName) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <?php foreach ($activeLocales as $locale => $name) : ?>
                            <li>
                                <?= $this->Form->create(null, ['url' => ['prefix' => false, 'plugin' => false, 'controller' => 'Language', 'action' => 'switch'], 'class' => 'm-0']) ?>
                                <?= $this->Form->hidden('locale', ['value' => $locale]) ?>
                                <?= $this->Form->hidden('redirect', ['value' => $this->getRequest()->getRequestTarget()]) ?>
                                <button type="submit" class="dropdown-item<?= $locale === $currentLocale ? ' active' : '' ?>" lang="<?= h(str_replace('_', '-', $locale)) ?>"><?= h($name) ?></button>
                                <?= $this->Form->end() ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
                <?php if ($user) : ?>
                    <li class="nav-item dropdown">
                        <button class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="<?= h((string)($user['username'] ?? '')) ?>">
                            <i class="bi bi-person-circle" aria-hidden="true"></i>
                            <span class="visually-hidden"><?= h((string)($user['username'] ?? '')) ?></span>
                            <span class="d-xl-none d-xxl-inline" aria-hidden="true"><?= h((string)($user['username'] ?? '')) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <?php if ($this->Access->seesInstructorDocuments()) : ?>
                                <li><?= $this->Html->link(__('Reviews'), ['prefix' => false, 'plugin' => false, 'controller' => 'Reviews', 'action' => 'index'], ['class' => 'dropdown-item']) ?></li>
                            <?php endif; ?>
                            <?php if (!empty($assistantOn)) : ?>
                                <li><?= $this->Html->link(__('Proposals'), ['prefix' => false, 'plugin' => false, 'controller' => 'Proposals', 'action' => 'index'], ['class' => 'dropdown-item']) ?></li>
                            <?php endif; ?>
                            <li><?= $this->Html->link(__('My account'), ['prefix' => false, 'plugin' => false, 'controller' => 'Account', 'action' => 'edit'], ['class' => 'dropdown-item']) ?></li>
                            <li><?= $this->Html->link(__('Change password'), ['prefix' => false, 'plugin' => 'CakeDC/Users', 'controller' => 'Users', 'action' => 'changePassword'], ['class' => 'dropdown-item']) ?></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><?= $this->Html->link(__('Sign out'), ['prefix' => false, 'plugin' => 'CakeDC/Users', 'controller' => 'Users', 'action' => 'logout'], ['class' => 'dropdown-item']) ?></li>
                        </ul>
                    </li>
                <?php else : ?>
                    <li class="nav-item"><?= $this->Html->link(__('Sign in'), ['prefix' => false, 'plugin' => 'CakeDC/Users', 'controller' => 'Users', 'action' => 'login'], ['class' => 'nav-link']) ?></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<main id="main" class="container py-4 flex-grow-1">
    <?= $this->Flash->render() ?>
    <?= $this->Flash->render('auth') ?>
    <?= $this->fetch('content') ?>
</main>
<footer class="border-top py-3 text-body-secondary small">
    <div class="container d-flex justify-content-between">
        <span><?= h(__('lo-cms: competency-based learning objects')) ?></span>
        <span><?= $this->Html->link(__('Licence: AGPL-3.0'), 'https://www.gnu.org/licenses/agpl-3.0.html', ['class' => 'link-secondary']) ?></span>
    </div>
</footer>
<?= $this->Html->script('/vendor/bootstrap/bootstrap.bundle.min.js') ?>
<?= $this->Html->script('app') ?>
<?php if (!empty($assistantOn)) : ?>
    <?= $this->element('assistant_panel') ?>
    <?= $this->Html->script('assistant') ?>
<?php endif; ?>
<?= $this->fetch('script') ?>
</body>
</html>
