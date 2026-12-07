<?php
declare(strict_types=1);

namespace App\Service\Courses;

use App\Model\Entity\Competency;
use App\Model\Entity\Course;
use App\Model\Entity\CourseOutlineItem;
use App\Model\Table\CourseOutlineItemsTable;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * A course outline read as a structure: groups, the activities and learning objects in each, and
 * the learning objects under each activity; with delivery-time totals and the sub-competencies the
 * course teaches.
 *
 * The rows need their learning activity (with its environment) and learning object (with its
 * competency and verb) loaded.
 */
class CourseOutline
{
    use LocatorAwareTrait;

    /**
     * @var list<\App\Model\Entity\CourseOutlineItem>
     */
    private array $items;

    /**
     * @param \App\Model\Entity\Course|null $course Course with its outline rows loaded
     * @param list<\App\Model\Entity\CourseOutlineItem>|null $items Rows, instead of a course's
     */
    public function __construct(?Course $course = null, ?array $items = null)
    {
        $this->items = $items ?? array_values((array)$course?->get('course_outline_items'));
    }

    /**
     * An outline from rows as the editor posts them (not saved), with their records loaded.
     *
     * @param array<mixed> $rows Posted rows
     * @return self
     */
    public static function fromPost(array $rows): self
    {
        $table = (new self())->fetchTable('CourseOutlineItems');
        $items = [];
        foreach (CourseOutlineItemsTable::normalize($rows) as $row) {
            $item = $table->newEntity($row, ['validate' => false]);
            assert($item instanceof CourseOutlineItem);
            $items[] = $item;
        }
        (new self())->load($items);

        return new self(null, $items);
    }

    /**
     * Load the activity and learning object of each row.
     *
     * @param list<\App\Model\Entity\CourseOutlineItem> $items Rows
     * @return void
     */
    private function load(array $items): void
    {
        $activityIds = array_filter(array_map(fn($i) => $i->learning_activity_id, $items));
        $objectIds = array_filter(array_map(fn($i) => $i->learning_object_id, $items));
        $activities = $activityIds ? $this->fetchTable('LearningActivities')->find()->contain(['PerformanceEnvironments'])
            ->where(['LearningActivities.id IN' => $activityIds])->all()->indexBy('id')->toArray() : [];
        $objects = $objectIds ? $this->fetchTable('LearningObjects')->find()->contain(['Competencies' => ['Verbs' => ['VerbDomains']]])
            ->where(['LearningObjects.id IN' => $objectIds])->all()->indexBy('id')->toArray() : [];
        foreach ($items as $item) {
            if ($item->learning_activity_id) {
                $item->set('learning_activity', $activities[$item->learning_activity_id] ?? null);
            }
            if ($item->learning_object_id) {
                $item->set('learning_object', $objects[$item->learning_object_id] ?? null);
            }
        }
    }

    /**
     * @return list<\App\Model\Entity\CourseOutlineItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * The outline as a tree: groups (the first may have no group row, for items above every
     * group), each with its entries (an activity or a learning object) and, under an activity,
     * its learning objects.
     *
     * @return list<array{group: \App\Model\Entity\CourseOutlineItem|null, entries: list<array{item: \App\Model\Entity\CourseOutlineItem, objects: list<\App\Model\Entity\CourseOutlineItem>}>}>
     */
    public function groups(): array
    {
        $groups = [];
        $current = null;
        foreach ($this->items as $item) {
            if ($item->type === CourseOutlineItem::GROUP) {
                $groups[] = ['group' => $item, 'entries' => []];
                $current = count($groups) - 1;
                continue;
            }
            if ($current === null) {
                $groups[] = ['group' => null, 'entries' => []];
                $current = 0;
            }
            $last = count($groups[$current]['entries']) - 1;
            if ($item->depth === 2 && $last >= 0) {
                $groups[$current]['entries'][$last]['objects'][] = $item;
            } else {
                $groups[$current]['entries'][] = ['item' => $item, 'objects' => []];
            }
        }

        return $groups;
    }

    /**
     * Delivery time of the activities in some rows: the total, and how many activities have none set.
     *
     * @param list<\App\Model\Entity\CourseOutlineItem>|null $items Rows (default: the whole outline)
     * @return array{minutes: int, unknown: int}
     */
    public function deliveryTime(?array $items = null): array
    {
        $minutes = 0;
        $unknown = 0;
        foreach ($items ?? $this->items as $item) {
            if ($item->type !== CourseOutlineItem::ACTIVITY) {
                continue;
            }
            $value = $item->get('learning_activity')?->get('delivery_minutes');
            if ($value === null) {
                $unknown++;
            } else {
                $minutes += (int)$value;
            }
        }

        return ['minutes' => $minutes, 'unknown' => $unknown];
    }

    /**
     * Delivery time of a group of {@see groups()}.
     *
     * @param array{group: \App\Model\Entity\CourseOutlineItem|null, entries: list<array{item: \App\Model\Entity\CourseOutlineItem, objects: list<\App\Model\Entity\CourseOutlineItem>}>} $group Group
     * @return array{minutes: int, unknown: int}
     */
    public function groupDeliveryTime(array $group): array
    {
        return $this->deliveryTime(array_map(fn($entry) => $entry['item'], $group['entries']));
    }

    /**
     * Ids of the learning objects in the outline, in order, once each.
     *
     * @return list<int>
     */
    public function learningObjectIds(): array
    {
        $ids = [];
        foreach ($this->items as $item) {
            if ($item->learning_object_id) {
                $ids[$item->learning_object_id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Sub-competencies the outline teaches, in outline order, each with the environments of the
     * activities that teach it.
     *
     * @return list<array{competency: \App\Model\Entity\Competency, objects: list<string>, environments: list<string>}>
     */
    public function competencies(): array
    {
        $out = [];
        $activity = null;
        foreach ($this->items as $item) {
            if ($item->type !== CourseOutlineItem::OBJECT) {
                $activity = $item->type === CourseOutlineItem::ACTIVITY ? $item->get('learning_activity') : null;
                continue;
            }
            $object = $item->get('learning_object');
            $competency = $object?->get('competency');
            if (!$competency instanceof Competency) {
                continue;
            }
            $key = (int)$competency->id;
            $out[$key] ??= ['competency' => $competency, 'objects' => [], 'environments' => []];
            $out[$key]['objects'][] = (string)$object->get('title');
            $code = $item->depth === 2 ? $activity?->get('performance_environment')?->get('code') : null;
            if ($code !== null && !in_array($code, $out[$key]['environments'], true)) {
                $out[$key]['environments'][] = (string)$code;
            }
        }

        return array_values($out);
    }
}
