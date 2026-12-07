<?php
declare(strict_types=1);

namespace App\Service\Curricula;

use App\Model\Entity\Curriculum;
use App\Model\Entity\CurriculumItem;

/**
 * A curriculum outline read as groups, each with its staffing processes, external training and
 * courses; with the planned duration of the courses.
 */
class CurriculumOutline
{
    /**
     * @var list<\App\Model\Entity\CurriculumItem>
     */
    private array $items;

    /**
     * @param \App\Model\Entity\Curriculum $curriculum Curriculum with its outline rows (and their records) loaded
     */
    public function __construct(Curriculum $curriculum)
    {
        $this->items = array_values((array)$curriculum->get('curriculum_items'));
    }

    /**
     * @return list<\App\Model\Entity\CurriculumItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * The outline as groups (the first may have no group row, for items above every group).
     *
     * @return list<array{group: \App\Model\Entity\CurriculumItem|null, entries: list<\App\Model\Entity\CurriculumItem>}>
     */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->items as $item) {
            if ($item->type === CurriculumItem::GROUP) {
                $groups[] = ['group' => $item, 'entries' => []];
                continue;
            }
            if (!$groups) {
                $groups[] = ['group' => null, 'entries' => []];
            }
            $groups[count($groups) - 1]['entries'][] = $item;
        }

        return $groups;
    }

    /**
     * Planned duration of the courses in some rows: the total, and how many courses have none.
     *
     * @param list<\App\Model\Entity\CurriculumItem>|null $items Rows (default: the whole outline)
     * @return array{minutes: int, unknown: int}
     */
    public function courseDuration(?array $items = null): array
    {
        $minutes = 0;
        $unknown = 0;
        foreach ($items ?? $this->items as $item) {
            if ($item->type !== CurriculumItem::COURSE) {
                continue;
            }
            $value = $item->get('course')?->get('duration_minutes');
            if ($value === null) {
                $unknown++;
            } else {
                $minutes += (int)$value;
            }
        }

        return ['minutes' => $minutes, 'unknown' => $unknown];
    }
}
