<?php
/**
 * One help topic, with the rest of the manual beside it.
 *
 * The figures' stylesheet is emitted with the page: a drawing is mostly <rect>, and a rect whose
 * rule never arrived is black.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $topic
 * @var string $title
 * @var string $body
 * @var string $language
 * @var string $renderedLanguage
 * @var array<string, list<array<string, mixed>>> $siblings
 */
use App\Service\Help\Figures;
use App\Service\Help\HelpSections;
use App\Service\Help\HelpTopics;

$this->assign('title', $title);
$this->start('css');
?>
<style>
<?= Figures::styles() ?>
.help-body h2 { margin-top: 2rem; font-size: 1.25rem; scroll-margin-top: 1rem; }
.help-body td, .help-body th { vertical-align: top; }
</style>
<?php $this->end(); ?>
<div class="row">
    <div class="col-lg-8">
        <nav aria-label="<?= h(__('Breadcrumb')) ?>">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><?= $this->Html->link(__('Help'), ['action' => 'index']) ?></li>
                <li class="breadcrumb-item active" aria-current="page"><?= h($title) ?></li>
            </ol>
        </nav>
        <h1 class="h3"><?= h($title) ?></h1>
        <?php if ($renderedLanguage !== $language) : ?>
            <div class="alert alert-info"><?= h(__('This topic has not been translated yet. It is shown in English.')) ?></div>
        <?php endif; ?>
        <div class="help-body" lang="<?= h($renderedLanguage) ?>">
            <?= HelpTopics::withAiMark(
                HelpTopics::withTableClass($body, 'table table-sm table-striped'),
                '<i class="bi bi-stars" aria-hidden="true"></i><span class="visually-hidden">' . h(__('Uses AI')) . '</span>',
            ) ?>
        </div>
    </div>
    <aside class="col-lg-4 mt-4 mt-lg-0">
        <div class="mb-3"><?= $this->element('help/search_form', ['query' => '', 'id' => 'help-menu-q']) ?></div>
        <nav aria-label="<?= h(__('Help topics')) ?>">
            <?php foreach ($siblings as $section => $topics) : ?>
                <h2 class="h6 mt-3 text-body-secondary"><?= h(HelpSections::label($section)) ?></h2>
                <div class="list-group list-group-flush">
                    <?php foreach ($topics as $sibling) : ?>
                        <?php $current = $sibling['slug'] === $topic['slug']; ?>
                        <?= $this->Html->link($sibling['title'], ['action' => 'view', $sibling['slug']], [
                            'class' => 'list-group-item list-group-item-action' . ($current ? ' active' : ''),
                        ] + ($current ? ['aria-current' => 'page'] : [])) ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
    </aside>
</div>
