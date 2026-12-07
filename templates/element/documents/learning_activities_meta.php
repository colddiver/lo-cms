<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Document $document
 */
$environment = $document->get('performance_environment');
$strategies = array_map(
    fn($s) => ($s->get('parent_lookup') ? $s->get('parent_lookup')->get('name') . ' › ' : '') . $s->get('name'),
    (array)$document->get('strategies'),
);
$resources = array_map(fn($r) => (string)$r->get('name'), (array)$document->get('resources'));
?>
<dl class="row mb-4">
    <dt class="col-sm-3"><?= h(__('Environment')) ?></dt>
    <dd class="col-sm-9"><?= $environment ? $this->Competency->environment($environment) . ' ' . $this->Ui->text($environment, 'name') : '<span class="text-body-secondary">' . h(__('Not set')) . '</span>' ?></dd>
    <dt class="col-sm-3"><?= h(__('Delivery time')) ?></dt>
    <dd class="col-sm-9"><?= $document->get('delivery_minutes') !== null ? h($this->Ui->duration((int)$document->get('delivery_minutes'))) : '<span class="text-body-secondary">' . h(__('Not set')) . '</span>' ?></dd>
    <dt class="col-sm-3"><?= h(__('Learning strategies')) ?></dt>
    <dd class="col-sm-9"><?= $strategies ? h(implode('; ', $strategies)) : '<span class="text-body-secondary">' . h(__('None')) . '</span>' ?></dd>
    <dt class="col-sm-3"><?= h(__('Resources')) ?></dt>
    <dd class="col-sm-9"><?= $resources ? h(implode(', ', $resources)) : '<span class="text-body-secondary">' . h(__('None')) . '</span>' ?></dd>
</dl>
