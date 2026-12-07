<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\Validation\Validator;

/**
 * References: shared material (guidelines, procedures, standards) that learning objects include
 * rather than copy. Optionally tied to a competency.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CompetenciesTable> $Competencies
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\LearningObjectReferencesTable> $LearningObjectReferences
 * @method \App\Model\Entity\ReferenceDocument newEmptyEntity()
 * @method \App\Model\Entity\ReferenceDocument newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\ReferenceDocument patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\ReferenceDocument get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ReferenceDocument|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\ReferenceDocument saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\ReferenceDocument> find(string $type = 'all', mixed ...$args)
 */
class ReferenceDocumentsTable extends DocumentsTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('Competencies');
        $this->hasMany('LearningObjectReferences');
    }

    /**
     * @inheritDoc
     */
    public function translatedFields(): array
    {
        return ['title', 'content'];
    }

    /**
     * @inheritDoc
     */
    public function markdownFields(): array
    {
        return ['content'];
    }

    /**
     * @inheritDoc
     */
    protected function unitJoin(): array
    {
        return ['reference_document_units', 'reference_document_id'];
    }

    /**
     * @inheritDoc
     */
    public function inUse(EntityInterface $entity): bool
    {
        return $this->LearningObjectReferences->exists(['reference_document_id' => $entity->get('id')]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return parent::validationDefault($validator)->allowEmptyString('competency_id');
    }
}
