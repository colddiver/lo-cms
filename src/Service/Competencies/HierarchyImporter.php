<?php
declare(strict_types=1);

namespace App\Service\Competencies;

use App\I18n\Locales;
use App\Model\Entity\Competency;
use App\Model\Table\CompetenciesTable;
use Cake\ORM\Locator\LocatorAwareTrait;
use JsonException;
use Throwable;

/**
 * Imports a competency hierarchy from JSON or CSV, matching nodes by key: a node whose key exists
 * is updated (texts, verb, parent), others are created. Nothing is deleted or retired. Every
 * write is one revision, and the import is all or nothing.
 *
 * JSON: a tree.
 *
 *     {"language": "en_CA", "competencies": [
 *       {"level": "area", "key": "safety", "label": {"en": "Workplace safety", "fr": "Sécurité au travail"},
 *        "children": [ ... {"level": "sub", "key": "fire-classes", "verb": "c-list",
 *                           "body": {"en": "the classes of fire", "fr": "les classes de feux"}} ]}
 *     ]}
 *
 * CSV: one row per node, parents before children, a header row. Columns: `key`, `parent`
 * (the parent's key, blank for an area), `level` (optional: deduced from the parent), `verb`
 * (sub-competencies), then `label_<language>` and `body_<language>`, such as `label_en`, `body_fr`.
 *
 * Languages are written as a locale (`fr_CA`) or a language (`fr`) and matched to the active
 * locales. The file's `language` (JSON) or its first text column (CSV) is the reference language
 * of new nodes.
 */
class HierarchyImporter
{
    use LocatorAwareTrait;

    /**
     * @var array<string, array{key: string, parent: string|null, level: string|null, verb: string|null, texts: array<string, array<string, string>>, line: int|string}>
     */
    private array $nodes = [];

    /**
     * @var list<string>
     */
    private array $errors = [];

    private string $reference;

    /**
     * Read a file's content.
     *
     * @param string $content File content
     * @param string $format json or csv
     * @return $this
     */
    public function read(string $content, string $format)
    {
        $this->nodes = [];
        $this->errors = [];
        $this->reference = Locales::default();
        $content = (string)preg_replace('/^\xEF\xBB\xBF/', '', $content);
        try {
            $format === 'csv' ? $this->readCsv($content) : $this->readJson($content);
        } catch (JsonException $e) {
            $this->errors[] = __('The file is not valid JSON: {0}', $e->getMessage());
        }

        return $this;
    }

    /**
     * What an import would do, or the problems that prevent it.
     *
     * @return array{errors: list<string>, create: int, update: int, unchanged: int}
     */
    public function plan(): array
    {
        $result = ['errors' => $this->errors, 'create' => 0, 'update' => 0, 'unchanged' => 0];
        if (!$this->nodes) {
            if (!$this->errors) {
                $result['errors'][] = __('The file holds no competencies.');
            }

            return $result;
        }
        $table = $this->competencies();
        $existing = $table->find()->select(['id', 'key', 'level'])->all()->combine('key', 'level')->toArray();
        $verbs = $this->fetchTable('Verbs')->find()->select(['key'])->all()->extract('key')->toList();
        $levels = [];
        foreach ($this->nodes as $key => $node) {
            $where = is_int($node['line']) ? __('Line {0}', $node['line']) : $node['line'];
            $parentLevel = null;
            if ($node['parent'] !== null) {
                $parentLevel = $levels[$node['parent']] ?? $existing[$node['parent']] ?? null;
                if ($parentLevel === null) {
                    $result['errors'][] = __('{0}: the parent "{1}" is neither earlier in the file nor in the hierarchy.', $where, $node['parent']);
                    continue;
                }
            }
            $level = $node['level'] ?? CompetenciesTable::childLevel($parentLevel);
            if ($level === null || !array_key_exists($level, CompetenciesTable::PARENT_LEVEL)) {
                $result['errors'][] = __('{0}: "{1}" cannot have competencies under it.', $where, (string)$node['parent']);
                continue;
            }
            if (CompetenciesTable::PARENT_LEVEL[$level] !== $parentLevel) {
                $result['errors'][] = __('{0}: a {1} cannot go there.', $where, CompetenciesTable::levelOptions()[$level]);
                continue;
            }
            $levels[$key] = $level;
            $field = $level === CompetenciesTable::SUB ? 'body' : 'label';
            if (!array_filter(array_column($node['texts'], $field))) {
                $result['errors'][] = __('{0}: "{1}" has no text.', $where, $key);
            }
            if ($level === CompetenciesTable::SUB && !in_array($node['verb'], $verbs, true)) {
                $result['errors'][] = __('{0}: unknown verb "{1}".', $where, (string)$node['verb']);
            }
            if (isset($existing[$key]) && $existing[$key] !== $level) {
                $result['errors'][] = __('{0}: "{1}" exists at another level.', $where, $key);
            }
            if (isset($existing[$key])) {
                $result['update']++;
            } else {
                $result['create']++;
            }
        }
        if ($result['errors']) {
            $result['create'] = $result['update'] = 0;
        }

        return $result;
    }

    /**
     * Import, all or nothing.
     *
     * @param string|null $comment Revision comment
     * @return array{errors: list<string>, create: int, update: int, unchanged: int}
     */
    public function apply(?string $comment = null): array
    {
        $plan = $this->plan();
        if ($plan['errors']) {
            return $plan;
        }
        $table = $this->competencies();
        $verbIds = $this->fetchTable('Verbs')->find('list', keyField: 'key', valueField: 'id')->toArray();
        $result = ['errors' => [], 'create' => 0, 'update' => 0, 'unchanged' => 0];
        try {
            $table->getConnection()->transactional(function () use ($table, $verbIds, $comment, &$result): void {
                $ids = [];
                foreach ($this->nodes as $key => $node) {
                    /** @var \App\Model\Entity\Competency|null $entity */
                    $entity = $table->find('forEditing')->where(['Competencies.key' => $key])->first();
                    $isNew = $entity === null;
                    if ($isNew) {
                        $entity = $table->newEmptyEntity();
                        $entity->patch(['key' => $key, 'reference_locale' => $this->reference, 'active' => true]);
                    }
                    $parentId = $node['parent'] !== null
                        ? ($ids[$node['parent']] ?? $table->find()->where(['key' => $node['parent']])->firstOrFail()->get('id'))
                        : null;
                    $parentLevel = $parentId !== null ? $table->get($parentId)->get('level') : null;
                    $entity->set('level', $node['level'] ?? CompetenciesTable::childLevel($parentLevel));
                    $entity->set('parent_id', $parentId);
                    if ($node['verb'] !== null) {
                        $entity->set('verb_id', $verbIds[$node['verb']] ?? null);
                    }
                    $this->setTexts($entity, $node['texts']);
                    if (!$isNew && !$entity->isDirty() && !$this->translationsDirty($entity)) {
                        $ids[$key] = $entity->get('id');
                        $result['unchanged']++;
                        continue;
                    }
                    $table->saveOrFail($entity, ['revisionComment' => $comment ?? __('Imported'), 'atomic' => false]);
                    $ids[$key] = $entity->get('id');
                    $result[$isNew ? 'create' : 'update']++;
                }
            });
        } catch (Throwable $e) {
            return ['errors' => [__('The import failed and nothing was changed: {0}', $e->getMessage())], 'create' => 0, 'update' => 0, 'unchanged' => 0];
        }

        return $result;
    }

    /**
     * @param \App\Model\Entity\Competency $entity Entity loaded with its translations
     * @param array<string, array<string, string>> $texts locale => field => text
     * @return void
     */
    private function setTexts(Competency $entity, array $texts): void
    {
        $reference = (string)$entity->get('reference_locale');
        $translations = (array)$entity->get('_translations');
        foreach ($texts as $locale => $fields) {
            foreach ($fields as $field => $text) {
                if ($locale === $reference) {
                    $entity->set($field, $text);
                } else {
                    $translations[$locale] ??= $entity->translation($locale);
                    if ($translations[$locale]->get($field) !== $text) {
                        $translations[$locale]->set($field, $text);
                    }
                }
            }
        }
        if ($translations) {
            $entity->set('_translations', $translations);
            $entity->setDirty('_translations', $this->translationsDirty($entity));
        }
    }

    /**
     * @param \App\Model\Entity\Competency $entity Entity
     * @return bool
     */
    private function translationsDirty(Competency $entity): bool
    {
        foreach ((array)$entity->get('_translations') as $translation) {
            if ($translation->isDirty()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $content JSON
     * @return void
     * @throws \JsonException
     */
    private function readJson(string $content): void
    {
        $data = json_decode($content, true, 64, JSON_THROW_ON_ERROR);
        $list = is_array($data) && array_is_list($data) ? $data : ($data['competencies'] ?? null);
        if (!is_array($list)) {
            $this->errors[] = __('The JSON file needs a "competencies" list.');

            return;
        }
        if (is_array($data) && isset($data['language'])) {
            $this->reference = $this->locale((string)$data['language']) ?? $this->reference;
        }
        $walk = function (array $items, ?string $parent, string $path) use (&$walk): void {
            foreach ($items as $i => $item) {
                $where = $path . '[' . $i . ']';
                if (!is_array($item) || empty($item['key']) || !is_string($item['key'])) {
                    $this->errors[] = __('{0}: every competency needs a "key".', $where);
                    continue;
                }
                $texts = [];
                foreach (['label', 'body'] as $field) {
                    foreach ((array)($item[$field] ?? []) as $language => $text) {
                        $locale = is_string($language) ? $this->locale($language) : $this->reference;
                        if ($locale === null) {
                            $this->errors[] = __('{0}: "{1}" is not an active language.', $where, (string)$language);
                        } elseif (trim((string)$text) !== '') {
                            $texts[$locale][$field] = trim((string)$text);
                        }
                    }
                }
                $this->add($item['key'], $parent, $item['level'] ?? null, $item['verb'] ?? null, $texts, $item['key']);
                $walk((array)($item['children'] ?? []), $item['key'], $where . '.children');
            }
        };
        $walk($list, null, 'competencies');
    }

    /**
     * @param string $content CSV
     * @return void
     */
    private function readCsv(string $content): void
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($content)) ?: [];
        $separator = substr_count((string)($lines[0] ?? ''), ';') > substr_count((string)($lines[0] ?? ''), ',') ? ';' : ',';
        $header = array_map(fn($h) => strtolower(trim((string)$h)), str_getcsv((string)array_shift($lines), $separator, '"', ''));
        if (!in_array('key', $header, true)) {
            $this->errors[] = __('The CSV file needs a header row with at least the columns key and parent.');

            return;
        }
        $columns = [];
        $first = null;
        foreach ($header as $i => $name) {
            if (preg_match('/^(label|body)_([a-z]{2}(?:_[a-z]{2})?)$/i', $name, $m)) {
                $locale = $this->locale($m[2]);
                if ($locale === null) {
                    $this->errors[] = __('Column {0}: "{1}" is not an active language.', $name, $m[2]);
                    continue;
                }
                $columns[$i] = [$m[1], $locale];
                $first ??= $locale;
            }
        }
        $this->reference = $first ?? $this->reference;
        foreach ($lines as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = str_getcsv($line, $separator, '"', '');
            $value = fn(string $column) => ($at = array_search($column, $header, true)) !== false ? trim((string)($row[$at] ?? '')) : '';
            $texts = [];
            foreach ($columns as $i => [$field, $locale]) {
                if (trim((string)($row[$i] ?? '')) !== '') {
                    $texts[$locale][$field] = trim((string)$row[$i]);
                }
            }
            $key = $value('key');
            if ($key === '') {
                $this->errors[] = __('Line {0}: no key.', $n + 2);
                continue;
            }
            $this->add($key, $value('parent') ?: null, $value('level') ?: null, $value('verb') ?: null, $texts, $n + 2);
        }
    }

    /**
     * @param string $key Key
     * @param string|null $parent Parent key
     * @param string|null $level Level
     * @param string|null $verb Verb key
     * @param array<string, array<string, string>> $texts Texts
     * @param string|int $line Where in the file
     * @return void
     */
    private function add(string $key, ?string $parent, ?string $level, ?string $verb, array $texts, int|string $line): void
    {
        if (!preg_match('/^[a-z0-9]+(?:[-.][a-z0-9]+)*$/', $key)) {
            $this->errors[] = __('"{0}": a key is lower-case letters, digits, hyphens and dots.', $key);

            return;
        }
        if (isset($this->nodes[$key])) {
            $this->errors[] = __('"{0}" appears twice in the file.', $key);

            return;
        }
        $this->nodes[$key] = compact('key', 'parent', 'level', 'verb', 'texts', 'line');
    }

    /**
     * An active locale for a locale or language code.
     *
     * @param string $code fr, fr_CA or fr-CA
     * @return string|null
     */
    private function locale(string $code): ?string
    {
        return Locales::match(trim($code));
    }

    /**
     * @return \App\Model\Table\CompetenciesTable
     */
    private function competencies(): CompetenciesTable
    {
        /** @var \App\Model\Table\CompetenciesTable */
        return $this->fetchTable('Competencies');
    }
}
