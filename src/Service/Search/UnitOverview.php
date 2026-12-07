<?php
declare(strict_types=1);

namespace App\Service\Search;

use App\Policy\AccessPolicy;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * What a reader may see of the courseware of one unit, or of all units: counts per document type
 * and the documents modified last. Learning activities and exams count only where the reader may
 * open them.
 */
class UnitOverview
{
    use LocatorAwareTrait;

    /**
     * @param \App\Policy\AccessPolicy $policy Access rules
     * @param array<string, mixed>|null $user The reader
     */
    public function __construct(private readonly AccessPolicy $policy, private readonly ?array $user)
    {
    }

    /**
     * Document types the reader may count in a unit (null: in every unit).
     *
     * @param int|null $unit Unit
     * @return list<string> Table aliases
     */
    public function types(?int $unit): array
    {
        $readable = $this->policy->readableUnits($this->user);
        $out = [];
        foreach (array_keys(CoursewareSearch::TYPES) as $type) {
            if (in_array($type, AccessPolicy::OPEN_DOCUMENTS, true) || $readable === null || ($unit !== null && in_array($unit, $readable, true))) {
                $out[] = $type;
            }
        }

        return $out;
    }

    /**
     * Number of documents in use per type.
     *
     * @param int|null $unit Unit, or null for all
     * @return array<string, int> Table alias => count
     */
    public function counts(?int $unit): array
    {
        $out = [];
        foreach ($this->types($unit) as $type) {
            /** @var \App\Model\Table\DocumentsTable $table */
            $table = $this->fetchTable($type);
            $out[$type] = $table->find('listing', units: $unit === null ? null : [$unit])->count();
        }

        return $out;
    }

    /**
     * The documents modified last, newest first.
     *
     * @param int|null $unit Unit, or null for all
     * @param int $limit How many
     * @return list<array{type: string, controller: string, document: \App\Model\Entity\Document}>
     */
    public function recent(?int $unit, int $limit = 10): array
    {
        $out = [];
        foreach ($this->types($unit) as $type) {
            /** @var \App\Model\Table\DocumentsTable $table */
            $table = $this->fetchTable($type);
            $query = $table->find('listing', retired: true, units: $unit === null ? null : [$unit])
                ->orderBy([$table->aliasField('modified') => 'DESC'], true)
                ->limit($limit);
            foreach ($query->all() as $document) {
                $out[] = ['type' => $type, 'controller' => CoursewareSearch::TYPES[$type], 'document' => $document];
            }
        }
        usort($out, fn($a, $b) => (string)$b['document']->get('modified') <=> (string)$a['document']->get('modified'));

        return array_slice($out, 0, $limit);
    }
}
