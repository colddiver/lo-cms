<?php
/**
 * The manual's contents page, or search results.
 *
 * @var \App\View\AppView $this
 * @var array<string, list<array<string, mixed>>> $sections
 * @var string $query
 * @var list<string> $words
 * @var list<array<string, mixed>> $results
 */
use App\Service\Help\HelpSections;
use App\Service\Help\HelpTopics;

$this->assign('title', __('Help'));
?>
<h1 class="h3"><?= h(__('Help')) ?></h1>
<p class="lead"><?= h(__('How lo-cms works, screen by screen, with the Floor Fire Warden course as the running example.')) ?></p>

<div class="row mb-4">
    <div class="col-md-6"><?= $this->element('help/search_form', ['query' => $query]) ?></div>
</div>

<?php if ($query !== '') : ?>
    <section aria-labelledby="help-results">
        <h2 id="help-results" class="h5">
            <?= h(__n('{0} topic mentions “{1}”', '{0} topics mention “{1}”', count($results), count($results), $query)) ?>
        </h2>
        <?php if (!$words) : ?>
            <p><?= h(__('Type a word of at least two letters.')) ?></p>
        <?php elseif (!$results) : ?>
            <p><?= h(__('Nothing in the help says all of those words. Try fewer of them, or another word for the same thing.')) ?></p>
        <?php else : ?>
            <ol class="list-unstyled">
                <?php foreach ($results as $result) : ?>
                    <li class="mb-3">
                        <h3 class="h6 mb-1"><?= $this->Html->link($result['title'], ['action' => 'view', $result['slug']]) ?></h3>
                        <ul class="list-unstyled ms-3">
                            <?php foreach ($result['sections'] as $section) : ?>
                                <li class="mb-1">
                                    <?php if ($section['heading'] !== null) : ?>
                                        <?= $this->Html->link($section['heading'], ['action' => 'view', $result['slug'], '#' => $section['anchor']]) ?><br>
                                    <?php endif; ?>
                                    <?php // Escaped by HelpSearch, with only <mark> around the words. ?>
                                    <span class="small text-body-secondary"><?= $section['excerpt'] ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
        <p><?= $this->Html->link(__('All help topics'), ['action' => 'index']) ?></p>
    </section>
<?php elseif (!$sections) : ?>
    <p class="text-body-secondary"><?= h(__('No help topics are available to you yet.')) ?></p>
<?php else : ?>
    <?php foreach ($sections as $section => $topics) : ?>
        <section class="mb-4">
            <h2 class="h5"><?= h(HelpSections::label($section)) ?></h2>
            <div class="row g-3">
                <?php foreach ($topics as $topic) : ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100">
                            <div class="card-body">
                                <h3 class="h6 mb-1">
                                    <i class="bi <?= h((string)$topic['icon']) ?> me-1" aria-hidden="true"></i>
                                    <?= $this->Html->link($topic['title'], ['action' => 'view', $topic['slug']], ['class' => 'stretched-link']) ?>
                                </h3>
                                <?php if ($topic['audience'] !== HelpTopics::AUDIENCE_EVERYONE) : ?>
                                    <p class="small text-body-secondary mb-0">
                                        <i class="bi bi-lock" aria-hidden="true"></i> <?= h(__('Not everyone can see this topic.')) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
