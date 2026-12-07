<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * A row of a curriculum outline: a group (depth 0), or a staffing process, external training or
 * course in a group (depth 1).
 *
 * @property int $id
 * @property int $curriculum_id
 * @property int $depth
 * @property string $type
 * @property int|null $staffing_process_id
 * @property int|null $external_training_id
 * @property int|null $course_id
 * @property string|null $title Group title, in the curriculum's reference language
 * @property array<string, string>|null $title_translations Group title in other languages
 * @property int $sort_order
 */
class CurriculumItem extends Entity
{
    use GroupTitleTrait;

    public const GROUP = 'group';
    public const STAFFING = 'staffing_process';
    public const EXTERNAL = 'external_training';
    public const COURSE = 'course';

    /**
     * Record types: type => [key field, table alias, controller].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const RECORDS = [
        self::STAFFING => ['staffing_process_id', 'StaffingProcesses', 'StaffingProcesses'],
        self::EXTERNAL => ['external_training_id', 'ExternalTrainings', 'ExternalTrainings'],
        self::COURSE => ['course_id', 'Courses', 'Courses'],
    ];

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['*' => true, 'id' => false];

    /**
     * Names of the record types, in the current locale.
     *
     * @return array<string, string>
     */
    public static function typeNames(): array
    {
        return [
            self::STAFFING => __('Staffing process'),
            self::EXTERNAL => __('External training'),
            self::COURSE => __('Course'),
        ];
    }

    /**
     * The linked record's id, for a row that is not a group.
     *
     * @return int|null
     */
    public function recordId(): ?int
    {
        $field = self::RECORDS[$this->type][0] ?? null;

        return $field === null ? null : ($this->get($field) === null ? null : (int)$this->get($field));
    }

    /**
     * The linked record, when loaded.
     *
     * @return \App\Model\Entity\Document|null
     */
    public function record(): ?Document
    {
        $property = [self::STAFFING => 'staffing_process', self::EXTERNAL => 'external_training', self::COURSE => 'course'][$this->type] ?? null;
        $record = $property === null ? null : $this->get($property);

        return $record instanceof Document ? $record : null;
    }
}
