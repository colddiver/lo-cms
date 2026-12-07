<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Course;
use App\Model\Entity\CourseOutlineItem;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Courses: a code, an introduction, a summary, course standards (for learners), course training
 * standards (for instructors), a schedule and a planned duration; prerequisite courses, exams in
 * order, and the outline: groups, learning activities and learning objects in reading order.
 *
 * @property \Cake\ORM\Association\BelongsToMany<\App\Model\Table\CoursesTable> $Prerequisites
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\CourseExamsTable> $CourseExams
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\CourseOutlineItemsTable> $CourseOutlineItems
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\PublicationsTable> $Publications
 * @method \App\Model\Entity\Course newEmptyEntity()
 * @method \App\Model\Entity\Course newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Course patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Course get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Course|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Course saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Course> find(string $type = 'all', mixed ...$args)
 */
class CoursesTable extends DocumentsTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(Course::class);
        $this->belongsToMany('Prerequisites', [
            'className' => 'Courses',
            'joinTable' => 'course_prerequisites',
            'foreignKey' => 'course_id',
            'targetForeignKey' => 'prerequisite_course_id',
            'sort' => ['Prerequisites.code' => 'ASC'],
        ]);
        $this->hasMany('CourseExams', [
            'sort' => ['CourseExams.sort_order' => 'ASC'],
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
        $this->hasMany('CourseOutlineItems', [
            'sort' => ['CourseOutlineItems.sort_order' => 'ASC'],
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
        // Drafts go with the course, files included; a course with an official release is in use.
        $this->hasMany('Publications', ['dependent' => true, 'cascadeCallbacks' => true]);
    }

    /**
     * @inheritDoc
     */
    public function translatedFields(): array
    {
        return ['title', 'introduction', 'summary', 'course_standards', 'training_standards', 'schedule'];
    }

    /**
     * @inheritDoc
     */
    public function markdownFields(): array
    {
        return ['introduction', 'summary', 'course_standards', 'training_standards', 'schedule'];
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['course_units', 'course_id'];
    }

    /**
     * @inheritDoc
     */
    protected function links(): array
    {
        return [
            'Prerequisites' => ['fields' => ['Prerequisites.id', 'Prerequisites.code']],
            'CourseExams' => ['fields' => ['id', 'course_id', 'exam_id', 'sort_order']],
            'CourseOutlineItems' => ['fields' => [
                'id', 'course_id', 'depth', 'type', 'learning_activity_id', 'learning_object_id', 'title', 'title_translations', 'sort_order',
            ]],
        ];
    }

    /**
     * A course another course requires, in a curriculum, or with an official release, is in use.
     *
     * @inheritDoc
     */
    public function inUse(EntityInterface $entity): bool
    {
        return $this->getConnection()->selectQuery(['course_id'], 'course_prerequisites')
            ->where(['prerequisite_course_id' => $entity->get('id')])
            ->execute()
            ->fetch() !== false
            || $this->fetchTable('CurriculumItems')->exists(['course_id' => $entity->get('id')])
            || $this->Publications->hasOfficial((int)$entity->get('id'));
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        parent::beforeMarshal($event, $data);
        if (isset($data['code']) && is_string($data['code'])) {
            $data['code'] = trim($data['code']);
        }
        if (isset($data['duration_minutes']) && $data['duration_minutes'] === '') {
            $data['duration_minutes'] = null;
        }
        if (isset($data['course_exams']) && is_array($data['course_exams'])) {
            $data['course_exams'] = LearningObjectsTable::ordered($data['course_exams'], 'exam_id');
        }
        if (isset($data['course_outline_items']) && is_array($data['course_outline_items'])) {
            $data['course_outline_items'] = CourseOutlineItemsTable::normalize($data['course_outline_items']);
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return parent::validationDefault($validator)
            ->requirePresence('code', 'create')
            ->notEmptyString('code', __('A course code is required.'))
            ->maxLength('code', 30)
            ->allowEmptyString('duration_minutes')
            ->nonNegativeInteger('duration_minutes', __('Minutes, as a whole number.'))
            ->lessThanOrEqual('duration_minutes', 1000000);
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules = parent::buildRules($rules);
        $rules->add($rules->isUnique(['code'], __('Another course has this code.')));
        $rules->add(
            function (EntityInterface $entity): bool {
                foreach ((array)$entity->get('course_outline_items') as $item) {
                    if ($item->get('type') === CourseOutlineItem::GROUP && trim((string)$item->get('title')) === '') {
                        return false;
                    }
                }

                return true;
            },
            'groupTitles',
            ['errorField' => 'course_outline_items', 'message' => __('Every group of the outline needs a title.')],
        );
        $rules->add(
            function (EntityInterface $entity): bool {
                if (!$entity->isDirty('prerequisites')) {
                    return true;
                }
                $ids = array_map(fn($course) => (int)$course->get('id'), (array)$entity->get('prerequisites'));

                return $entity->isNew() ? true : !$this->leadsTo($ids, (int)$entity->get('id'));
            },
            'noCycle',
            ['errorField' => 'prerequisites', 'message' => __('A course cannot require itself, directly or through its prerequisites.')],
        );

        return $rules;
    }

    /**
     * Whether a course is among these courses or, through their prerequisites, required by them.
     *
     * @param list<int> $start Courses to start from
     * @param int $target Course looked for
     * @return bool
     */
    public function leadsTo(array $start, int $target): bool
    {
        $seen = [];
        $queue = $start;
        while ($queue) {
            $id = array_shift($queue);
            if ($id === $target) {
                return true;
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $next = $this->getConnection()->selectQuery(['prerequisite_course_id'], 'course_prerequisites')
                ->where(['course_id' => $id])
                ->execute()
                ->fetchAll('assoc');
            foreach ($next as $row) {
                $queue[] = (int)$row['prerequisite_course_id'];
            }
        }

        return false;
    }

    /**
     * Ids of the courses that use a learning activity or learning object in their outline, or an
     * exam.
     *
     * @param string $field learning_activity_id, learning_object_id or exam_id
     * @param int $id The record
     * @return list<int>
     */
    public function idsUsing(string $field, int $id): array
    {
        $table = $field === 'exam_id' ? $this->CourseExams : $this->CourseOutlineItems;

        return array_values(array_unique(array_map('intval', $table->find()
            ->select(['course_id'])
            ->where([$field => $id])
            ->all()
            ->extract('course_id')
            ->toList())));
    }
}
