<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\CurriculumItem;
use App\Model\Entity\ExternalTraining;
use ArrayObject;
use Cake\Event\EventInterface;
use Cake\Validation\Validator;

/**
 * External training: training given by a provider outside the organization (a certification, a
 * college course, a manufacturer's course), and the competencies it gives.
 *
 * @method \App\Model\Entity\ExternalTraining newEmptyEntity()
 * @method \App\Model\Entity\ExternalTraining get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class ExternalTrainingsTable extends CompetencySourcesTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(ExternalTraining::class);
    }

    /**
     * @inheritDoc
     */
    protected function coveredJoin(): array
    {
        return ['ExternalTrainingCompetencies', 'external_training_id'];
    }

    /**
     * @inheritDoc
     */
    public function curriculumType(): string
    {
        return CurriculumItem::EXTERNAL;
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['external_training_units', 'external_training_id'];
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        parent::beforeMarshal($event, $data);
        if (isset($data['provider']) && is_string($data['provider'])) {
            $data['provider'] = trim($data['provider']) === '' ? null : trim($data['provider']);
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return parent::validationDefault($validator)->allowEmptyString('provider')->maxLength('provider', 255);
    }
}
