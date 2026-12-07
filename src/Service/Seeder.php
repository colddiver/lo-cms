<?php
declare(strict_types=1);

namespace App\Service;

use App\I18n\Locales;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;

/**
 * Loads config/seed/taxonomy.php: languages, a first unit, verb taxonomy,
 * performance environments and lookups, in English and French.
 *
 * Idempotent: rows are matched by key; existing rows are left alone, so an
 * organization's edits survive a re-run.
 */
class Seeder
{
    use LocatorAwareTrait;

    /**
     * @var array<string, int> Rows created per table
     */
    protected array $created = [];

    /**
     * @param string|null $file Seed file
     * @return array<string, int> Rows created per table
     */
    public function run(?string $file = null): array
    {
        $data = require $file ?? CONFIG . 'seed' . DS . 'taxonomy.php';
        $this->created = [];
        $connection = $this->fetchTable('Languages')->getConnection();
        $connection->transactional(function () use ($data): void {
            $this->languages($data['languages']);
            $this->units($data['units']);
            $domains = $this->verbDomains($data['verb_domains']);
            $this->verbs($data['verbs'], $domains);
            $this->environments($data['performance_environments']);
            $this->lookups($data['lookups']);
        });
        Locales::clear();

        return $this->created;
    }

    /**
     * @param list<array<string, mixed>> $rows Rows
     * @return void
     */
    protected function languages(array $rows): void
    {
        $table = $this->fetchTable('Languages');
        foreach ($rows as $row) {
            if (!$table->exists(['locale' => $row['locale']])) {
                $this->save($table, $table->newEntity($row + ['active' => true], ['accessibleFields' => ['*' => true]]));
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $rows Rows
     * @return void
     */
    protected function units(array $rows): void
    {
        $table = $this->fetchTable('Units');
        foreach ($rows as $i => $row) {
            if (!$table->exists(['key' => $row['key']])) {
                $this->saveTranslated($table, ['key' => $row['key'], 'sort_order' => $i + 1], ['name' => $row['en']], ['name' => $row['fr']]);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $rows Rows
     * @return array<string, int> Domain key => id
     */
    protected function verbDomains(array $rows): array
    {
        $table = $this->fetchTable('VerbDomains');
        $ids = [];
        foreach ($rows as $row) {
            $existing = $table->find()->where(['key' => $row['key']])->first();
            $entity = $existing ?? $this->saveTranslated(
                $table,
                ['key' => $row['key'], 'sort_order' => $row['sort_order']],
                ['name' => $row['en']],
                ['name' => $row['fr']],
            );
            $ids[$row['key']] = (int)$entity->get('id');
        }

        return $ids;
    }

    /**
     * @param array<string, list<array<int, mixed>>> $byDomain Verbs per domain
     * @param array<string, int> $domains Domain ids
     * @return void
     */
    protected function verbs(array $byDomain, array $domains): void
    {
        $table = $this->fetchTable('Verbs');
        foreach ($byDomain as $domain => $verbs) {
            foreach ($verbs as $i => [$key, $level, $en, $enDef, $fr, $frDef]) {
                if ($table->exists(['key' => $key])) {
                    continue;
                }
                $this->saveTranslated($table, [
                    'verb_domain_id' => $domains[$domain],
                    'key' => $key,
                    'rank' => $domain === 'cognitive' ? $level : null,
                    'complexity' => $domain === 'psychomotor' ? $level : null,
                    'sort_order' => $i + 1,
                    'active' => true,
                ], ['name' => $en, 'definition' => $enDef], ['name' => $fr, 'definition' => $frDef]);
            }
        }
    }

    /**
     * @param list<array<int, string>> $rows Rows
     * @return void
     */
    protected function environments(array $rows): void
    {
        $table = $this->fetchTable('PerformanceEnvironments');
        foreach ($rows as $i => [$code, $en, $enDef, $fr, $frDef]) {
            if (!$table->exists(['code' => $code])) {
                $this->saveTranslated(
                    $table,
                    ['code' => $code, 'sort_order' => $i + 1, 'active' => true],
                    ['name' => $en, 'definition' => $enDef],
                    ['name' => $fr, 'definition' => $frDef],
                );
            }
        }
    }

    /**
     * @param array<string, list<array<int, mixed>>> $byType Lookups per type
     * @return void
     */
    protected function lookups(array $byType): void
    {
        $table = $this->fetchTable('Lookups');
        foreach ($byType as $type => $entries) {
            foreach ($entries as $i => [$key, $en, $fr, $children]) {
                $parent = $table->find()->where(['type' => $type, 'key' => $key])->first()
                    ?? $this->saveTranslated(
                        $table,
                        ['type' => $type, 'key' => $key, 'sort_order' => $i + 1, 'active' => true],
                        ['name' => $en],
                        ['name' => $fr],
                    );
                foreach ($children as $j => [$childKey, $childEn, $childFr]) {
                    if (!$table->exists(['type' => $type, 'key' => $childKey])) {
                        $this->saveTranslated($table, [
                            'type' => $type, 'key' => $childKey, 'parent_id' => $parent->get('id'),
                            'sort_order' => $j + 1, 'active' => true,
                        ], ['name' => $childEn], ['name' => $childFr]);
                    }
                }
            }
        }
    }

    /**
     * Save a record with English as reference language and a French translation.
     *
     * @param \Cake\ORM\Table $table Table
     * @param array<string, mixed> $fields Untranslated fields
     * @param array<string, mixed> $en English text
     * @param array<string, mixed> $fr French text
     * @return \Cake\Datasource\EntityInterface
     */
    protected function saveTranslated(Table $table, array $fields, array $en, array $fr): EntityInterface
    {
        $entity = $table->newEntity($fields + $en + [
            'reference_locale' => 'en_CA',
            '_translations' => ['fr_CA' => $fr],
        ], ['accessibleFields' => ['*' => true]]);

        return $this->save($table, $entity);
    }

    /**
     * @param \Cake\ORM\Table $table Table
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return \Cake\Datasource\EntityInterface
     */
    protected function save(Table $table, EntityInterface $entity): EntityInterface
    {
        $table->saveOrFail($entity, ['atomic' => false]);
        $this->created[$table->getAlias()] = ($this->created[$table->getAlias()] ?? 0) + 1;

        return $entity;
    }
}
