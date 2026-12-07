<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Table\CompetenciesTable;
use App\Service\Search\CoursewareSearch;

/**
 * Search across courseware, with facets on document type, unit, learning strategy and each level
 * of the competency hierarchy. Readers find what they may open.
 */
class SearchController extends AppController
{
    private const PER_PAGE = 50;

    /**
     * @return void
     */
    public function index(): void
    {
        $words = trim((string)$this->request->getQuery('q'));
        $chosen = [];
        foreach (CoursewareSearch::FACETS as $facet) {
            $values = $this->request->getQuery($facet);
            $values = array_map('strval', is_array($values) ? $values : [$values]);
            $chosen[$facet] = array_values(array_unique(array_filter($values, fn($v) => ctype_digit($v) || array_key_exists($v, CoursewareSearch::TYPES))));
        }
        $searched = $words !== '' || array_filter($chosen) !== [] || $this->request->getQuery('all');
        $found = $searched ? (new CoursewareSearch($this->policy(), $this->userData()))->search($words, $chosen) : ['results' => [], 'facets' => []];
        $page = max(1, (int)$this->request->getQuery('page'));
        $this->set('results', array_slice($found['results'], ($page - 1) * self::PER_PAGE, self::PER_PAGE));
        $this->set('total', count($found['results']));
        $this->set('pages', max(1, (int)ceil(count($found['results']) / self::PER_PAGE)));
        $this->set('page', $page);
        $this->set('facets', $found['facets']);
        $this->set('labels', $searched ? $this->labels($found['facets']) : []);
        $this->set(compact('words', 'chosen', 'searched'));
    }

    /**
     * Names of the facet values found, in the current locale.
     *
     * @param array<string, array<string, int>> $facets Counts by facet and value
     * @return array<string, array<string, string>>
     */
    private function labels(array $facets): array
    {
        $labels = ['type' => array_map(fn(array $names) => $names[1], CoursewareSearch::typeNames())];
        $ids = fn(string $facet) => array_map('intval', array_keys($facets[$facet] ?? [])) ?: [0];
        $labels['unit'] = array_map('strval', $this->fetchTable('Units')->find('list')->where(['Units.id IN' => $ids('unit')])->toArray());
        $labels['strategy'] = [];
        foreach ($this->fetchTable('Lookups')->find()->contain(['ParentLookups'])->where(['Lookups.id IN' => $ids('strategy')])->all() as $lookup) {
            $parent = $lookup->get('parent_lookup');
            $labels['strategy'][(string)$lookup->get('id')] = ($parent ? $parent->get('name') . ' › ' : '') . $lookup->get('name');
        }
        $nodes = array_merge(...array_map($ids, [CompetenciesTable::AREA, CompetenciesTable::GENERAL, CompetenciesTable::SPECIFIC, CompetenciesTable::SUB]));
        foreach ($this->fetchTable('Competencies')->find()->contain(['Verbs'])->where(['Competencies.id IN' => $nodes])->orderByAsc('lft')->all() as $node) {
            $labels[(string)$node->get('level')][(string)$node->get('id')] = (string)$node->get('text');
        }

        return $labels;
    }
}
