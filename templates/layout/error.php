<?php
/**
 * @var \App\View\AppView $this
 */
?>
<!DOCTYPE html>
<html lang="<?= h(str_replace('_', '-', \Cake\I18n\I18n::getLocale())) ?>">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($this->fetch('title')) ?> · <?= h(__('lo-cms')) ?></title>
    <?= $this->Html->css(['/vendor/bootstrap/bootstrap.min.css', 'app']) ?>
</head>
<body>
<main class="container py-5">
    <?= $this->Flash->render() ?>
    <?= $this->fetch('content') ?>
    <p class="mt-4"><?= $this->Html->link(__('Back to the home page'), '/') ?></p>
</main>
</body>
</html>
