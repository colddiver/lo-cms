<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\CoveredCompetency;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * Base for the competencies a document gives, each at an environment, saved through the document.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CompetenciesTable> $Competencies
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\PerformanceEnvironmentsTable> $PerformanceEnvironments
 */
abstract class CoveredCompetenciesTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(CoveredCompetency::class);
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
