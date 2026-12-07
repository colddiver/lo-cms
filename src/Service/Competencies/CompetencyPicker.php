<?php
declare(strict_types=1);

namespace App\Service\Competencies;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * What the competency rows editor (templates/element/competency_rows.php) needs: the hierarchy
 * with each node's path, and the environments with the guideline's expectations.
 */
class CompetencyPicker
{
    use LocatorAwareTrait;

    /**
     * @return array{nodes: list<\App\Model\Entity\Competency>, byId: array<int, \App\Model\Entity\Competency>, paths: array<int, string>, environmentOptions: array<int, string>, environmentCodes: array<int, string>, guideline: array<string, array{codes: list<string>, message: string}>}
     */
    public function viewVars(): array
    {
        /** @var \App\Model\Table\CompetenciesTable $competencies */
        $competencies = $this->fetchTable('Competencies');
        /** @var list<\App\Model\Entity\Competency> $nodes */
        $nodes = $competencies->find('ordered', retired: true)->all()->toList();
        $byId = [];
        foreach ($nodes as $node) {
            $byId[$node->id] = $node;
        }
        $environments = $this->fetchTable('PerformanceEnvironments')->find()->where(['active' => true])->orderByAsc('sort_order')->all();

        return [
            'nodes' => $nodes,
            'byId' => $byId,
            'paths' => self::paths($byId),
            'environmentOptions' => $environments->combine('id', fn($e) => $e->get('code') . ' – ' . $e->get('name'))->toArray(),
            'environmentCodes' => $environments->combine('id', 'code')->toArray(),
            'guideline' => EnvironmentGuideline::forScript(),
        ];
    }

    /**
     * Each node's path as text, for the picker's search and the rows' captions.
     *
     * @param array<int, \App\Model\Entity\Competency> $byId Nodes by id
     * @return array<int, string>
     */
    public static function paths(array $byId): array
    {
        $paths = [];
        foreach ($byId as $id => $node) {
            $parts = [];
            for ($parent = $byId[$node->parent_id ?? 0] ?? null; $parent !== null; $parent = $byId[$parent->parent_id ?? 0] ?? null) {
                array_unshift($parts, $parent->text);
            }
            $paths[$id] = implode(' › ', $parts);
        }

        return $paths;
    }
}
