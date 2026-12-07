<?php
declare(strict_types=1);

namespace App\Ai;

use App\Model\Table\SettingsTable;
use Cake\ORM\TableRegistry;
use Cake\Utility\Security;
use SensitiveParameter;
use Throwable;

/**
 * Resolves AI configuration: the settings page first, the server's
 * environment second (field by field: a blank field falls back), off last.
 *
 * - Connections (up to four): name, type, endpoint, key, default model.
 *   Environment: AI_CONNECTION_<n>_{NAME,TYPE,ENDPOINT,KEY,MODEL}.
 * - Categories (translation, drafting, analysis, assistant): connection
 *   (1..4 or off), model override, timeout, output and input limits.
 *   Environment: AI_CATEGORY_<CATEGORY>=<n>|off.
 * - What may be sent: per category, the record types allowed to leave the server.
 *
 * API keys are stored encrypted with the application's salt.
 */
class AiSettings
{
    public const MAX_CONNECTIONS = 4;
    public const CATEGORIES = ['translation', 'drafting', 'analysis', 'assistant'];

    /**
     * Record types content may come from, for the "what may be sent" setting.
     *
     * @var list<string>
     */
    public const SOURCES = [
        'Competencies', 'CompetencyTables', 'ReferenceDocuments', 'LearningObjects',
        'LearningActivities', 'Exams', 'Courses', 'Curricula', 'ExternalTrainings', 'StaffingProcesses', 'GlossaryTerms', 'Verbs',
    ];

    /**
     * Defaults per category: [timeout seconds, max output tokens, max input characters].
     *
     * @var array<string, array{timeout: int, max_tokens: int, max_input_chars: int}>
     */
    public const LIMITS = [
        'translation' => ['timeout' => 60, 'max_tokens' => 8000, 'max_input_chars' => 40000],
        'drafting' => ['timeout' => 180, 'max_tokens' => 16000, 'max_input_chars' => 60000],
        'analysis' => ['timeout' => 120, 'max_tokens' => 8000, 'max_input_chars' => 60000],
        'assistant' => ['timeout' => 180, 'max_tokens' => 16000, 'max_input_chars' => 100000],
    ];

    /**
     * @param array<string, mixed> $stored Values from the settings page (ai.* keys)
     * @param array<string, string|false> $env Environment
     */
    public function __construct(private array $stored = [], private array $env = [])
    {
    }

    /**
     * From the settings table and the process environment.
     *
     * @return self
     */
    public static function load(): self
    {
        $stored = [];
        try {
            $settings = TableRegistry::getTableLocator()->get('Settings');
            if (!$settings instanceof SettingsTable) {
                return new self([], getenv());
            }
            foreach (['ai.connections', 'ai.categories', 'ai.sendable'] as $key) {
                $stored[$key] = $settings->getValue($key);
            }
        } catch (Throwable) {
            // No database yet.
        }

        return new self($stored, getenv());
    }

    /**
     * @param int $n Connection number, 1..4
     * @return \App\Ai\Connection|null
     */
    public function connection(int $n): ?Connection
    {
        $row = (array)($this->stored['ai.connections'][$n] ?? []);
        $field = function (string $name) use ($row, $n): ?string {
            $value = $row[$name] ?? null;
            if ($name === 'key' && !empty($row['key_enc'])) {
                $value = self::decrypt((string)$row['key_enc']);
            }
            if ($value === null || $value === '') {
                $value = $this->env["AI_CONNECTION_{$n}_" . strtoupper($name)] ?? null;
            }

            return $value === false || $value === null || $value === '' ? null : (string)$value;
        };
        $type = $field('type');
        if (!in_array($type, [Connection::ANTHROPIC, Connection::OPENAI, Connection::FIXTURE], true)) {
            return null;
        }

        return new Connection($field('name') ?? "connection {$n}", $type, $field('endpoint'), $field('key'), $field('model'));
    }

    /**
     * Connections configured, by number.
     *
     * @return array<int, \App\Ai\Connection>
     */
    public function connections(): array
    {
        $out = [];
        for ($n = 1; $n <= self::MAX_CONNECTIONS; $n++) {
            $connection = $this->connection($n);
            if ($connection !== null) {
                $out[$n] = $connection;
            }
        }

        return $out;
    }

    /**
     * The category's settings: connection number (null = off), model, limits.
     *
     * @param string $category Category
     * @return array{connection: int|null, model: string|null, timeout: int, max_tokens: int, max_input_chars: int}
     */
    public function category(string $category): array
    {
        $row = (array)($this->stored['ai.categories'][$category] ?? []);
        $connection = $row['connection'] ?? null;
        if ($connection === null || $connection === '') {
            $connection = $this->env['AI_CATEGORY_' . strtoupper($category)] ?? null;
        }
        $connection = is_numeric($connection) && (int)$connection >= 1 && (int)$connection <= self::MAX_CONNECTIONS ? (int)$connection : null;
        $limits = self::LIMITS[$category] ?? self::LIMITS['analysis'];
        foreach ($limits as $key => $default) {
            if (isset($row[$key]) && is_numeric($row[$key]) && (int)$row[$key] > 0) {
                $limits[$key] = (int)$row[$key];
            }
        }

        return ['connection' => $connection, 'model' => ($row['model'] ?? '') !== '' ? (string)$row['model'] : null] + $limits;
    }

    /**
     * Whether content from this record type may be sent for this category.
     *
     * @param string $category Category
     * @param string|null $source Table alias, or null when no record content is sent
     * @return bool
     */
    public function maySend(string $category, ?string $source): bool
    {
        if ($source === null) {
            return true;
        }
        $sendable = $this->stored['ai.sendable'][$category] ?? null;
        if (!is_array($sendable)) {
            // Until an administrator decides, exams stay in-house.
            return $source !== 'Exams';
        }

        return in_array($source, $sendable, true);
    }

    /**
     * Names of the record types, in the current locale.
     *
     * @return array<string, string>
     */
    public static function sourceLabels(): array
    {
        return [
            'Competencies' => __('Competency hierarchy'),
            'CompetencyTables' => __('Competency tables'),
            'ReferenceDocuments' => __('References'),
            'LearningObjects' => __('Learning objects'),
            'LearningActivities' => __('Learning activities'),
            'Exams' => __('Exams'),
            'Courses' => __('Courses'),
            'Curricula' => __('Curricula'),
            'ExternalTrainings' => __('External training'),
            'StaffingProcesses' => __('Staffing processes'),
            'GlossaryTerms' => __('Glossary'),
            'Verbs' => __('Verbs'),
        ];
    }

    /**
     * @param string $key Plain API key
     * @return string
     */
    public static function encrypt(#[SensitiveParameter] string $key): string
    {
        return base64_encode(Security::encrypt($key, Security::getSalt()));
    }

    /**
     * @param string $value Encrypted key
     * @return string|null
     */
    public static function decrypt(string $value): ?string
    {
        $raw = base64_decode($value, true);
        if ($raw === false) {
            return null;
        }

        return Security::decrypt($raw, Security::getSalt());
    }
}
