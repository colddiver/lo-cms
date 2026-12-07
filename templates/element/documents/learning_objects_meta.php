<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 * @var list<string> $competencyPath
 * @var bool $signedIn
 */
$competency = $document->get('competency');
$path = $competencyPath;
array_pop($path);
?>
<div class="card mb-4">
    <div class="card-body py-2">
        <div class="small text-body-secondary"><?= h(implode(' › ', $path)) ?></div>
        <div class="fw-semibold"><?= $competency ? ($signedIn ? $this->Competency->link($competency) : $this->Competency->text($competency)) : '' ?>
            <?php if ($competency?->verb?->get('verb_domain')) : ?>
                <span class="badge text-bg-light border fw-normal"><?= h((string)$competency->verb->get('verb_domain')->get('name')) ?></span>
            <?php endif; ?>
        </div>
    </div>
</div>
