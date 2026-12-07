<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\CurriculumItem;
use Cake\Database\Schema\TableSchemaInterface;

/**
 * Rows of a curriculum outline, in reading order (see the Curricula migration).
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CurriculaTable> $Curricula
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\StaffingProcessesTable> $StaffingProcesses
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\ExternalTrainingsTable> $ExternalTrainings
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CoursesTable> $Courses
 * @method \App\Model\Entity\CurriculumItem newEmptyEntity()
 */
class CurriculumItemsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(CurriculumItem::class);
        $this->belongsTo('Curricula');
        $this->belongsTo('StaffingProcesses');
        $this->belongsTo('ExternalTrainings');
        $this->belongsTo('Courses');
    }

    /**
     * @return \Cake\Database\Schema\TableSchemaInterface
     */
    public function getSchema(): TableSchemaInterface
    {
        return parent::getSchema()->setColumnType('title_translations', 'json');
    }

    /**
     * Outline rows as posted, made consistent and numbered: a group keeps its title (trimmed, with
     * blank translations dropped) at depth 0; a staffing process, external training or course
     * needs its record and sits at depth 1.
     *
     * @param array<mixed> $rows Submitted rows, in order
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = (string)($row['type'] ?? '');
            $item = ['type' => $type, 'title' => null, 'title_translations' => null, 'depth' => 1];
            foreach (CurriculumItem::RECORDS as [$field]) {
                $item[$field] = null;
            }
            if ($type === CurriculumItem::GROUP) {
                $translations = array_filter(
                    array_map(fn($t) => trim((string)$t), is_array($row['title_translations'] ?? null) ? $row['title_translations'] : []),
                    fn($t) => $t !== '',
                );
                $item['title'] = trim((string)($row['title'] ?? ''));
                $item['title_translations'] = $translations ?: null;
                $item['depth'] = 0;
            } elseif (isset(CurriculumItem::RECORDS[$type])) {
                $field = CurriculumItem::RECORDS[$type][0];
                $item[$field] = (int)($row[$field] ?? 0);
                if ($item[$field] <= 0) {
                    continue;
                }
            } else {
                continue;
            }
            $item['sort_order'] = count($out) + 1;
            $out[] = $item;
        }

        return $out;
    }
}
