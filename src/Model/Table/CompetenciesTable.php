<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\Help\HelpSearch;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior\TreeBehavior;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\Utility\Text;
use Cake\Validation\Validator;

/**
 * The competency hierarchy, one tree for the organization:
 * area › general › specific › sub-competency.
 *
 * Areas, general and specific competencies have a label; a sub-competency is a verb and a body,
 * shown as "verb body". Retired nodes (active = false) are hidden from pickers but kept wherever
 * they are used. Versioned (Revisions).
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\VerbsTable> $Verbs
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CompetenciesTable> $ParentCompetencies
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\CompetenciesTable> $ChildCompetencies
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\CompetencyTableItemsTable> $CompetencyTableItems
 * @method \App\Model\Entity\Competency newEmptyEntity()
 * @method \App\Model\Entity\Competency newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Competency patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Competency get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Competency|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Competency saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Competency> find(string $type = 'all', mixed ...$args)
 */
class CompetenciesTable extends AppTable
{
    public const AREA = 'area';
    public const GENERAL = 'general';
    public const SPECIFIC = 'specific';
    public const SUB = 'sub';

    /**
     * Each level and the level its parent must have (null: at the root).
     *
     * @var array<string, string|null>
     */
    public const PARENT_LEVEL = [
        self::AREA => null,
        self::GENERAL => self::AREA,
        self::SPECIFIC => self::GENERAL,
        self::SUB => self::SPECIFIC,
    ];

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('label');
        $this->addBehavior('Tree', ['recoverOrder' => ['lft' => 'ASC']]);
        $this->addBehavior('Translatable', ['fields' => ['label', 'body']]);
        $this->addBehavior('Revisions', ['exclude' => [
            'created', 'modified', 'created_by', 'modified_by', '_locale', '_untranslated', 'lft', 'rght',
        ]]);
        $this->belongsTo('Verbs');
        $this->belongsTo('ParentCompetencies', ['className' => 'Competencies', 'foreignKey' => 'parent_id']);
        $this->hasMany('ChildCompetencies', ['className' => 'Competencies', 'foreignKey' => 'parent_id', 'sort' => ['ChildCompetencies.lft' => 'ASC']]);
        $this->hasMany('CompetencyTableItems');
    }

    /**
     * Level names in the current locale.
     *
     * @return array<string, string>
     */
    public static function levelOptions(): array
    {
        return [
            self::AREA => __('Competency area'),
            self::GENERAL => __('General competency'),
            self::SPECIFIC => __('Specific competency'),
            self::SUB => __('Sub-competency'),
        ];
    }

    /**
     * The level a child of this level has, or null for a sub-competency.
     *
     * @param string|null $level Parent's level (null: the root)
     * @return string|null
     */
    public static function childLevel(?string $level): ?string
    {
        $child = array_search($level, self::PARENT_LEVEL, true);

        return $child === false ? null : (string)$child;
    }

    /**
     * Blank optional fields mean none; a key is generated when left blank.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Data
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data): void
    {
        foreach (['parent_id', 'verb_id'] as $field) {
            if (isset($data[$field]) && $data[$field] === '') {
                $data[$field] = null;
            }
        }
        if (isset($data['key']) && is_string($data['key'])) {
            $data['key'] = trim($data['key']);
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if ($entity->get('level') === self::SUB) {
            $entity->set('label', null);
        } else {
            $entity->set('verb_id', null);
            $entity->set('body', null);
        }
        if (!$entity->get('key')) {
            $entity->set('key', $this->uniqueKey((string)($entity->get('label') ?? $entity->get('body') ?? $entity->get('level'))));
        }
    }

    /**
     * A key from some words, unique in the table.
     *
     * @param string $words Words
     * @return string
     */
    public function uniqueKey(string $words): string
    {
        $base = substr(trim(strtolower(Text::slug(HelpSearch::fold($words))), '-'), 0, 60) ?: 'competency';
        $key = $base;
        $n = 2;
        while ($this->exists(['key' => $key])) {
            $key = $base . '-' . $n++;
        }

        return $key;
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->inList('level', array_keys(self::PARENT_LEVEL))
            ->requirePresence('level', 'create')
            ->allowEmptyString('key')
            ->add('key', 'format', [
                'rule' => ['custom', '/^[a-z0-9]+(?:[-.][a-z0-9]+)*$/'],
                'message' => __('Lower-case letters, digits, hyphens and dots.'),
            ])
            ->maxLength('key', 100)
            ->requirePresence('label', fn($context) => $context['newRecord'] && $this->levelOf($context) !== self::SUB, __('A label is required.'))
            ->requirePresence(['verb_id', 'body'], fn($context) => $context['newRecord'] && $this->levelOf($context) === self::SUB)
            ->notEmptyString('label', __('A label is required.'), fn($context) => !in_array($this->levelOf($context), [self::SUB, null], true))
            ->notEmptyString('verb_id', __('Choose a verb.'), fn($context) => ($context['data']['level'] ?? null) === self::SUB)
            ->notEmptyString('body', __('Write what the person does, after the verb.'), fn($context) => ($context['data']['level'] ?? null) === self::SUB)
            ->maxLength('label', 500)
            ->boolean('active');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        return $validator->allowEmptyString('label')->allowEmptyString('body');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['key'], __('This key is already used.')));
        $rules->add($rules->existsIn('verb_id', 'Verbs'));
        $rules->add(function (EntityInterface $entity): bool|string {
            $expected = self::PARENT_LEVEL[(string)$entity->get('level')] ?? null;
            $parentId = $entity->get('parent_id');
            if ($parentId === null) {
                return $expected === null ? true : __('A {0} goes under a {1}.', self::levelOptions()[$entity->get('level')], self::levelOptions()[$expected]);
            }
            $parent = $this->find()->select(['id', 'level'])->where(['id' => $parentId])->first();
            if ($parent === null) {
                return __('The parent does not exist.');
            }
            if ($parent->get('level') !== $expected) {
                return $expected === null
                    ? __('A competency area is at the top of the hierarchy.')
                    : __('A {0} goes under a {1}.', self::levelOptions()[$entity->get('level')], self::levelOptions()[$expected]);
            }

            return true;
        }, 'level', ['errorField' => 'parent_id']);
        $rules->add(function (EntityInterface $entity): bool|string {
            // A node with children cannot change level: its children would be at the wrong level.
            if ($entity->isNew() || !$entity->isDirty('level')) {
                return true;
            }

            return $this->tree()->childCount($entity, true) === 0 ? true : __('A competency with competencies under it cannot change level.');
        }, 'levelWithChildren', ['errorField' => 'level']);
        $rules->addDelete(function (EntityInterface $entity): bool|string {
            return $this->tree()->childCount($entity, true) === 0 && !$this->CompetencyTableItems->exists(['competency_id' => $entity->get('id')])
                ? true
                : __('This competency is used; retire it instead.');
        }, 'inUse', ['errorField' => 'id']);

        return $rules;
    }

    /**
     * Nodes with their verbs, in tree order.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @param bool $retired Include retired nodes
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findOrdered(SelectQuery $query, bool $retired = false): SelectQuery
    {
        $query->contain(['Verbs' => ['VerbDomains']])->orderByAsc($this->aliasField('lft'));
        if (!$retired) {
            $query->where([$this->aliasField('active') => true]);
        }

        return $query;
    }

    /**
     * Whether a node is used: it has children, or a competency table, learning object, reference,
     * exam, external training or staffing process uses it.
     *
     * @param \Cake\Datasource\EntityInterface $entity Node
     * @return bool
     */
    public function inUse(EntityInterface $entity): bool
    {
        $id = $entity->get('id');
        if ($this->tree()->childCount($entity, true) > 0 || $this->CompetencyTableItems->exists(['competency_id' => $id])) {
            return true;
        }
        $locator = $this->associations()->getTableLocator();
        foreach (['LearningObjects' => 'competency_id', 'ReferenceDocuments' => 'competency_id'] as $table => $field) {
            if ($locator->get($table)->exists([$field => $id])) {
                return true;
            }
        }

        foreach (['exam_competencies', 'external_training_competencies', 'staffing_process_competencies'] as $join) {
            if ($this->getConnection()->selectQuery(['competency_id'], $join)->where(['competency_id' => $id])->limit(1)->execute()->fetch()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Options for pickers, in tree order: sub-competencies grouped under the path of their
     * specific competency (for a select with option groups), or every node indented by depth.
     *
     * @param bool $subOnly Sub-competencies only, grouped
     * @param list<int> $keep Retired nodes to include anyway (already chosen)
     * @return array<string|int, mixed>
     */
    public function pickerOptions(bool $subOnly = true, array $keep = []): array
    {
        $nodes = $this->find('ordered', retired: true)->all()->toList();
        $byId = [];
        foreach ($nodes as $node) {
            $byId[$node->id] = $node;
        }
        $out = [];
        foreach ($nodes as $node) {
            if (!$node->active && !in_array($node->id, $keep, true)) {
                continue;
            }
            $path = [];
            for ($parent = $byId[$node->parent_id ?? 0] ?? null; $parent !== null; $parent = $byId[$parent->parent_id ?? 0] ?? null) {
                array_unshift($path, $parent->text);
            }
            if ($subOnly) {
                if ($node->level === self::SUB) {
                    $out[implode(' › ', $path)][$node->id] = $node->text;
                }
            } else {
                $out[$node->id] = str_repeat('— ', count($path)) . $node->text;
            }
        }

        return $out;
    }

    /**
     * Labels of a node's ancestors and the node, area first.
     *
     * @param int $id Node id
     * @return list<string>
     */
    public function pathTexts(int $id): array
    {
        return array_map(fn($node) => (string)$node->text, $this->find('path', for: $id)->contain(['Verbs'])->all()->toList());
    }

    /**
     * Ancestors of a node, from the area down, without the node.
     *
     * @param int $id Node id
     * @return list<\App\Model\Entity\Competency>
     */
    public function ancestors(int $id): array
    {
        /** @var list<\App\Model\Entity\Competency> $path */
        $path = $this->find('path', for: $id)->contain(['Verbs'])->all()->toList();
        array_pop($path);

        return $path;
    }

    /**
     * Sub-competencies whose body is close to the given one: reuse before creating.
     *
     * Words are folded (case, accents), short and common words ignored, and nodes scored by the
     * share of words they have in common (Dice coefficient). Bodies are compared in every language
     * the node is written in.
     *
     * @param string $body Body being written
     * @param int|null $exclude Node to leave out (the one being edited)
     * @param int $limit Results
     * @return list<array{competency: \App\Model\Entity\Competency, score: float}>
     */
    public function similar(string $body, ?int $exclude = null, int $limit = 5): array
    {
        $words = self::significantWords($body);
        if (count($words) < 2) {
            return [];
        }
        $candidates = $this->find('translations')
            ->find('ordered')
            ->where([$this->aliasField('level') => self::SUB]);
        if ($exclude !== null) {
            $candidates->where([$this->aliasField('id') . ' !=' => $exclude]);
        }
        $scored = [];
        foreach ($candidates->all() as $candidate) {
            $texts = [(string)$candidate->get('body')];
            foreach ((array)$candidate->get('_translations') as $translation) {
                $texts[] = (string)$translation->get('body');
            }
            $best = 0.0;
            foreach ($texts as $text) {
                $other = self::significantWords($text);
                if ($other) {
                    $best = max($best, 2 * count(array_intersect($words, $other)) / (count($words) + count($other)));
                }
            }
            if ($best >= 0.5) {
                $scored[] = ['competency' => $candidate, 'score' => round($best, 2)];
            }
        }
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }

    /**
     * Distinct folded words of three letters or more, minus common English and French words.
     *
     * @param string $text Text
     * @return list<string>
     */
    public static function significantWords(string $text): array
    {
        static $stop = [
            'the', 'and', 'for', 'with', 'from', 'into', 'its', 'their', 'that', 'this', 'when', 'all',
            'les', 'des', 'une', 'pour', 'avec', 'dans', 'sur', 'par', 'aux', 'son', 'ses', 'leur', 'leurs', 'qui', 'que', 'est',
        ];
        $words = preg_split('/[^\p{L}\p{N}]+/u', HelpSearch::fold($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, fn($w) => mb_strlen($w) >= 3 && !in_array($w, $stop, true))));
    }

    /**
     * @param array<string, mixed> $context Validation context
     * @return string|null
     */
    private function levelOf(array $context): ?string
    {
        $level = $context['data']['level'] ?? null;

        return is_string($level) ? $level : null;
    }

    /**
     * @return \Cake\ORM\Behavior\TreeBehavior
     */
    public function tree(): TreeBehavior
    {
        /** @var \Cake\ORM\Behavior\TreeBehavior */
        return $this->getBehavior('Tree');
    }
}
