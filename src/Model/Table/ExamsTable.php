<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;

/**
 * Exams: learner copy, answer sheet, answer key and marking guide, and the sub-competencies they
 * assess. Never sent to an AI model unless an administrator allows it.
 *
 * @property \Cake\ORM\Association\BelongsToMany<\App\Model\Table\CompetenciesTable> $Competencies
 * @method \App\Model\Entity\Exam newEmptyEntity()
 * @method \App\Model\Entity\Exam newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Exam patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Exam get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Exam|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Exam saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Exam> find(string $type = 'all', mixed ...$args)
 */
class ExamsTable extends DocumentsTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsToMany('Competencies', [
            'joinTable' => 'exam_competencies',
            'foreignKey' => 'exam_id',
            'targetForeignKey' => 'competency_id',
            'sort' => ['Competencies.lft' => 'ASC'],
        ]);
    }

    /**
     * @inheritDoc
     */
    public function translatedFields(): array
    {
        return ['title', 'learner_copy', 'answer_sheet', 'answer_key', 'marking_guide'];
    }

    /**
     * @inheritDoc
     */
    public function markdownFields(): array
    {
        return ['learner_copy', 'answer_sheet', 'answer_key', 'marking_guide'];
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['exam_units', 'exam_id'];
    }

    /**
     * @inheritDoc
     */
    protected function links(): array
    {
        return ['Competencies' => ['fields' => ['Competencies.id', 'Competencies.key']]];
    }

    /**
     * An exam of a course is in use.
     *
     * @inheritDoc
     */
    public function inUse(EntityInterface $entity): bool
    {
        return $this->fetchTable('CourseExams')->exists(['exam_id' => $entity->get('id')]);
    }
}
