<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\CourseOutlineItem;
use Cake\Database\Schema\TableSchemaInterface;

/**
 * Rows of a course outline, in reading order (see the Courses migration).
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CoursesTable> $Courses
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\LearningActivitiesTable> $LearningActivities
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\LearningObjectsTable> $LearningObjects
 * @method \App\Model\Entity\CourseOutlineItem newEmptyEntity()
 */
class CourseOutlineItemsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(CourseOutlineItem::class);
        $this->belongsTo('Courses');
        $this->belongsTo('LearningActivities');
        $this->belongsTo('LearningObjects');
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
     * blank translations dropped); an activity or learning object needs its record; a learning
     * object sits under an activity (depth 2) only when an activity of the same group is above it;
     * rows before the first group sit at depth 1 with no group.
     *
     * @param array<mixed> $rows Submitted rows, in order
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $rows): array
    {
        $out = [];
        $underActivity = false;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = (string)($row['type'] ?? '');
            $item = ['type' => $type, 'learning_activity_id' => null, 'learning_object_id' => null, 'title' => null, 'title_translations' => null];
            if ($type === CourseOutlineItem::GROUP) {
                $translations = array_filter(
                    array_map(fn($t) => trim((string)$t), is_array($row['title_translations'] ?? null) ? $row['title_translations'] : []),
                    fn($t) => $t !== '',
                );
                $item['title'] = trim((string)($row['title'] ?? ''));
                $item['title_translations'] = $translations ?: null;
                $item['depth'] = 0;
                $underActivity = false;
            } elseif ($type === CourseOutlineItem::ACTIVITY) {
                $item['learning_activity_id'] = (int)($row['learning_activity_id'] ?? 0);
                if ($item['learning_activity_id'] <= 0) {
                    continue;
                }
                $item['depth'] = 1;
                $underActivity = true;
            } elseif ($type === CourseOutlineItem::OBJECT) {
                $item['learning_object_id'] = (int)($row['learning_object_id'] ?? 0);
                if ($item['learning_object_id'] <= 0) {
                    continue;
                }
                $item['depth'] = $underActivity && (int)($row['depth'] ?? 1) === 2 ? 2 : 1;
                if ($item['depth'] === 1) {
                    $underActivity = false;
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
