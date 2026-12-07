<?php
/**
 * Draft a branch of the hierarchy with AI: the material and where the branch goes; then the draft
 * to review, each new competency kept or left out, its text and verb editable; then create.
 *
 * @var \App\View\AppView $this
 * @var array{nodes: list<array<string, mixed>>, notes: string, run_id: int|null}|null $draft
 * @var list<array{node: array<string, mixed>, depth: int, existing: \App\Model\Entity\Competency|null, similar: list<array{competency: \App\Model\Entity\Competency, score: float}>}> $review
 * @var list<string> $errors
 * @var int|null $parentId
 * @var string $locale
 * @var array<string, string> $locales
 * @var array<int|string, string> $parentOptions
 * @var array<string, array<int, string>> $verbs
 * @var string|null $material
 */
use App\Model\Table\CompetenciesTable;

$this->assign('title', __('Draft a branch with AI'));
$levels = CompetenciesTable::levelOptions();
$lang = h(str_replace('_', '-', $locale));
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><?= $this->Html->link(__('Competency hierarchy'), ['action' => 'index']) ?></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h(__('Draft a branch with AI')) ?></li>
    </ol>
</nav>
<h1 class="h3 mb-3"><?= h(__('Draft a branch with AI')) ?> <?= $this->Ui->helpLink('drafting-a-branch') ?></h1>

<?php if ($draft === null) : ?>
    <p><?= h(__('From material your organization owns (a job description, an occupational standard, an old course outline), a model proposes areas, general, specific and sub-competencies, using those that already exist. You review the draft before anything is added.')) ?></p>
    <?= $this->Form->create(null, ['type' => 'file', 'id' => 'branch-material']) ?>
    <?= $this->Form->control('material', [
        'type' => 'textarea',
        'rows' => 12,
        'label' => __('Material'),
        'value' => $material ?? '',
        'required' => false,
        'help' => __('Paste the text. What you paste is sent to the AI service your administrators chose.'),
    ]) ?>
    <?= $this->Form->control('file', ['type' => 'file', 'label' => __('Or a text file'), 'accept' => '.txt,.md,.markdown,text/plain,text/markdown', 'required' => false]) ?>
    <div class="row g-3">
        <div class="col-md-8"><?= $this->Form->control('parent_id', ['label' => __('Where the branch goes'), 'options' => $parentOptions, 'value' => (string)$parentId]) ?></div>
        <div class="col-md-4"><?= $this->Form->control('locale', ['label' => __('Language of the competencies'), 'options' => $locales, 'value' => $locale]) ?></div>
    </div>
    <?= $this->Form->hidden('step', ['value' => 'draft']) ?>
    <?= $this->Form->button('<i class="bi bi-stars" aria-hidden="true"></i> ' . h(__('Draft the branch')), ['escapeTitle' => false]) ?>
    <?= $this->Form->end() ?>
<?php else : ?>
    <p><?= h(__('Check each competency: keep it or leave it out, and correct its text or verb. A competency left out leaves out what is under it. Those already in the hierarchy are used as they are.')) ?></p>
    <p class="small text-body-secondary"><?= h(__('Goes {0}, in {1}.', $parentOptions[(string)$parentId] ?? $parentOptions[$parentId ?? ''] ?? '', $locales[$locale] ?? $locale)) ?></p>
    <?php if ($errors) : ?>
        <div class="alert alert-danger">
            <h2 class="h6"><?= h(__('Nothing was added')) ?></h2>
            <ul class="mb-0"><?php foreach ($errors as $error) : ?><li><?= h($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
    <?php if ($draft['notes'] !== '') : ?>
        <div class="alert alert-light border small" id="branch-notes"><?= h($draft['notes']) ?></div>
    <?php endif; ?>
    <?= $this->Form->create(null, ['id' => 'branch-review']) ?>
    <?= $this->Form->hidden('step', ['value' => 'create']) ?>
    <?= $this->Form->hidden('parent_id', ['value' => (string)$parentId]) ?>
    <?= $this->Form->hidden('locale', ['value' => $locale]) ?>
    <?= $this->Form->hidden('ai_run_id', ['value' => (string)$draft['run_id']]) ?>
    <?= $this->Form->hidden('notes', ['value' => $draft['notes']]) ?>
    <ul class="list-group mb-3" id="branch-nodes">
        <?php foreach ($review as $i => $row) : ?>
            <?php
            $node = $row['node'];
            $name = fn(string $field) => 'nodes[' . $i . '][' . $field . ']';
            $sub = ($node['level'] ?? '') === CompetenciesTable::SUB;
            $id = 'branch-node-' . $i;
            ?>
            <li class="list-group-item d-flex gap-2 align-items-start" style="padding-left: <?= 1 + 1.5 * $row['depth'] ?>rem"
                data-ref="<?= h((string)$node['ref']) ?>" data-parent="<?= h((string)($node['parent'] ?? '')) ?>">
                <?php foreach (['ref', 'parent', 'level', 'existing'] as $field) : ?>
                    <input type="hidden" name="<?= $name($field) ?>" value="<?= h((string)($node[$field] ?? '')) ?>">
                <?php endforeach; ?>
                <?php if ($row['existing'] !== null) : ?>
                    <i class="bi bi-check2-circle text-success mt-1" aria-hidden="true"></i>
                    <div>
                        <span class="badge text-bg-light border"><?= h($levels[$node['level']] ?? '') ?></span>
                        <?= $this->Html->link($row['existing']->text, ['action' => 'view', $row['existing']->id], ['target' => '_blank']) ?>
                        <div class="small text-body-secondary"><?= h(__('Already in the hierarchy: used as it is.')) ?></div>
                    </div>
                <?php else : ?>
                    <input type="checkbox" class="form-check-input mt-2" id="<?= $id ?>" name="<?= $name('keep') ?>" value="1" <?= !empty($node['keep']) ? 'checked' : '' ?>
                        aria-label="<?= h(__('Keep this competency')) ?>" data-branch-keep>
                    <div class="flex-grow-1">
                        <label class="badge text-bg-primary-subtle text-primary-emphasis border mb-1" for="<?= $id ?>"><?= h($levels[$node['level']] ?? '') ?> · <?= h(__('new')) ?></label>
                        <?php if ($sub) : ?>
                            <div class="d-flex gap-2">
                                <select name="<?= $name('verb_id') ?>" class="form-select form-select-sm w-auto" aria-label="<?= h(__('Verb')) ?>">
                                    <?php foreach ($verbs as $domain => $options) : ?>
                                        <optgroup label="<?= h($domain) ?>">
                                            <?php foreach ($options as $value => $text) : ?>
                                                <option value="<?= h((string)$value) ?>" <?= (string)$value === (string)($node['verb_id'] ?? '') ? 'selected' : '' ?>><?= h($text) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" name="<?= $name('body') ?>" value="<?= h((string)($node['body'] ?? '')) ?>" class="form-control form-control-sm" maxlength="500"
                                    aria-label="<?= h(__('What the person does, after the verb')) ?>" lang="<?= $lang ?>">
                            </div>
                            <?php if ($row['similar']) : ?>
                                <div class="small text-warning-emphasis mt-1" data-branch-similar>
                                    <?= h(__('Similar sub-competencies already exist:')) ?>
                                    <?php foreach ($row['similar'] as $j => $hit) : ?>
                                        <?= $j ? '·' : '' ?> <?= $this->Html->link($hit['competency']->text, ['action' => 'view', $hit['competency']->id], ['target' => '_blank']) ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php else : ?>
                            <input type="text" name="<?= $name('label') ?>" value="<?= h((string)($node['label'] ?? '')) ?>" class="form-control form-control-sm fw-semibold" maxlength="500"
                                aria-label="<?= h(__('Label')) ?>" lang="<?= $lang ?>">
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <div class="d-flex gap-2">
        <?= $this->Form->button(__('Add the competencies kept')) ?>
        <?= $this->Html->link(__('Start over'), ['action' => 'draftBranch'], ['class' => 'btn btn-outline-secondary']) ?>
    </div>
    <?= $this->Form->end() ?>
    <?= $this->Html->script('competency-branch', ['block' => true]) ?>
<?php endif; ?>
