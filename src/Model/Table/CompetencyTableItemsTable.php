<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Rows of competency tables, saved through their table: one save of the table, one revision
 * holding all its rows.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CompetencyTablesTable> $CompetencyTables
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CompetenciesTable> $Competencies
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\PerformanceEnvironmentsTable> $PerformanceEnvironments
 * @method \App\Model\Entity\CompetencyTableItem newEmptyEntity()
 * @method \App\Model\Entity\CompetencyTableItem newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\CompetencyTableItem patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\CompetencyTableItem get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CompetencyTableItem|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\CompetencyTableItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\CompetencyTableItem> find(string $type = 'all', mixed ...$args)
 */
class CompetencyTableItemsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('CompetencyTables');
        $this->belongsTo('Competencies');
        $this->belongsTo('PerformanceEnvironments');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->notEmptyString('competency_id')
            ->notEmptyString('performance_environment_id', __('Choose an environment.'))
            ->integer('sort_order');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('competency_id', 'Competencies'));
        $rules->add($rules->existsIn('performance_environment_id', 'PerformanceEnvironments'));

        return $rules;
    }
}
