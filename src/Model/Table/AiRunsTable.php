<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * One row per AI call: task, category, provider, model, user, record,
 * tokens, latency, outcome. Failures too.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\UsersTable> $Users
 */
class AiRunsTable extends Table
{
    public const OUTCOME_OK = 'ok';
    public const OUTCOME_ERROR = 'error';
    public const OUTCOME_REFUSED = 'refused';
    public const OUTCOME_OFF = 'off';

    /**
     * Outcome names in the current locale.
     *
     * @return array<string, string>
     */
    public static function outcomeOptions(): array
    {
        return [
            self::OUTCOME_OK => __('Done'),
            self::OUTCOME_ERROR => __('Error'),
            self::OUTCOME_REFUSED => __('Refused'),
            self::OUTCOME_OFF => __('Off'),
        ];
    }

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->addBehavior('Footprint');
        $this->belongsTo('Users', ['joinType' => 'LEFT']);
    }
}
