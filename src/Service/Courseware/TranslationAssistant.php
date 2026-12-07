<?php
declare(strict_types=1);

namespace App\Service\Courseware;

use App\Ai\AiClient;
use App\Ai\AiRequest;
use App\Ai\JsonAnswer;
use App\I18n\Locales;
use App\Model\Table\DocumentsTable;
use App\Model\Table\GlossaryTermsTable;
use Cake\ORM\Locator\LocatorAwareTrait;
use Locale;

/**
 * AI translation of a document (category `translation`): a whole record into another language, or
 * only the changes made to the reference since a translation was made (language sync). The
 * glossary's terms go with every request. Results fill the translation editor; a person reviews
 * and saves them, and until then the translation is marked "needs review".
 */
class TranslationAssistant
{
    use LocatorAwareTrait;

    public const CATEGORY = 'translation';

    /**
     * @param \App\Ai\AiClient $client Gateway
     */
    public function __construct(private readonly AiClient $client)
    {
    }

    /**
     * Whether translation is offered for this record type.
     *
     * @param string $source Table alias
     * @return bool
     */
    public function isEnabled(string $source): bool
    {
        return $this->client->isOffered(self::CATEGORY, $source);
    }

    /**
     * Translate every non-empty field.
     *
     * @param \App\Model\Table\DocumentsTable $table Document table
     * @param array<string, string> $reference Field => reference text
     * @param string $locale Target locale
     * @param int|null $id Document id
     * @param string|null $from Reference locale (default: the application's)
     * @return array{fields: array<string, string>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function translate(DocumentsTable $table, array $reference, string $locale, ?int $id, ?string $from = null): array
    {
        $from ??= Locales::default();
        $source = array_filter($reference, fn($text) => trim((string)$text) !== '');
        if ($source === []) {
            return ['fields' => [], 'run_id' => null];
        }
        $prompt = implode("\n", [
            $this->glossary($from, $locale, implode("\n", $source)),
            'Fields to translate (JSON):',
            (string)json_encode($source, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        ]);
        $system = implode("\n", [
            sprintf('Translate training material from %s into %s.', $this->name($from), $this->name($locale)),
            'It is courseware for an organization that trains people against defined competencies; keep its terms consistent.',
            'Each field is Markdown: keep its structure exactly (headings, lists, tables, emphasis, code), every link target and',
            'every "attachment:" link unchanged, and placeholders such as {0} as they are. Translate link text and image descriptions.',
            'Use the glossary\'s translations for its terms. Write natural, plain text for the reader, not a word-for-word copy.',
            'Answer with a JSON object only, with exactly the same keys, each holding the translated text.',
        ]);
        $response = $this->client->run(
            new AiRequest('courseware.translate', self::CATEGORY, $prompt, $system, $table->getRegistryAlias(), $id),
            fn(string $answer): ?string => $this->check($answer, $source),
        );

        return ['fields' => $this->fields($response->text, array_keys($source)), 'run_id' => $response->runId];
    }

    /**
     * Carry what changed in the reference into an existing translation, field by field, keeping the
     * translation's own wording where the reference did not change.
     *
     * @param \App\Model\Table\DocumentsTable $table Document table
     * @param array<string, mixed> $before The reference when the translation was made (a revision)
     * @param array<string, string> $reference The reference now
     * @param array<string, string> $translation The translation now
     * @param string $locale Target locale
     * @param int $id Document id
     * @param string|null $from Reference locale
     * @return array{fields: array<string, string>, run_id: int|null}
     * @throws \App\Ai\AiUnavailableException
     */
    public function sync(DocumentsTable $table, array $before, array $reference, array $translation, string $locale, int $id, ?string $from = null): array
    {
        $from ??= Locales::default();
        $changed = [];
        foreach ($reference as $field => $now) {
            $then = (string)($before[$field] ?? '');
            if (trim($now) !== trim($then)) {
                $changed[$field] = ['reference_before' => $then, 'reference_after' => $now, 'translation' => (string)($translation[$field] ?? '')];
            }
        }
        if ($changed === []) {
            return ['fields' => [], 'run_id' => null];
        }
        $toTranslate = array_filter(array_map(fn($c) => $c['reference_after'], $changed), fn($text) => trim($text) !== '');
        $prompt = implode("\n", [
            $this->glossary($from, $locale, implode("\n", $toTranslate)),
            'Changed fields (JSON): for each, the reference before and after the change, and the current translation.',
            (string)json_encode($changed, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        ]);
        $system = implode("\n", [
            sprintf('The %s reference text of training material was edited. Update its %s translation to match.', $this->name($from), $this->name($locale)),
            'For each field, apply to the translation only what changed between the reference before and after; keep every other',
            'sentence of the translation exactly as it is, since its wording may be deliberate. If the translation is empty, translate',
            'the reference after the change. Keep Markdown structure, link targets, "attachment:" links and placeholders such as {0}.',
            'Use the glossary\'s translations for its terms.',
            'Answer with a JSON object only: the same keys, each holding the updated translation.',
        ]);
        $response = $this->client->run(
            new AiRequest('courseware.sync', self::CATEGORY, $prompt, $system, $table->getRegistryAlias(), $id),
            fn(string $answer): ?string => $this->check($answer, $toTranslate),
        );
        $fields = $this->fields($response->text, array_keys($changed));
        foreach ($changed as $field => $change) {
            if (trim($change['reference_after']) === '') {
                $fields[$field] = '';
            }
        }

        return ['fields' => $fields, 'run_id' => $response->runId];
    }

    /**
     * @param string $answer Model answer
     * @param array<string, string> $source Field => text sent
     * @return string|null Problem, or null when the answer can be used
     */
    private function check(string $answer, array $source): ?string
    {
        $data = JsonAnswer::decode($answer);
        if ($data === null) {
            return 'not a JSON object';
        }
        foreach ($source as $field => $text) {
            if (!isset($data[$field]) || !is_string($data[$field]) || trim($data[$field]) === '') {
                return "field {$field} missing";
            }
            $problem = MarkdownGuard::problem($text, $data[$field]);
            if ($problem !== null) {
                return "{$field}: {$problem}";
            }
        }

        return null;
    }

    /**
     * @param string $answer Checked answer
     * @param list<string> $keys Fields asked for
     * @return array<string, string>
     */
    private function fields(string $answer, array $keys): array
    {
        $data = (array)JsonAnswer::decode($answer);
        $out = [];
        foreach ($keys as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $out[$field] = $data[$field];
            }
        }

        return $out;
    }

    /**
     * @param string $from Source locale
     * @param string $to Target locale
     * @param string $text Text to translate
     * @return string
     */
    private function glossary(string $from, string $to, string $text): string
    {
        /** @var \App\Model\Table\GlossaryTermsTable $terms */
        $terms = $this->fetchTable('GlossaryTerms');
        assert($terms instanceof GlossaryTermsTable);
        $pairs = $terms->pairs($from, $to, $text);
        if ($pairs === []) {
            return 'Glossary: (no terms in this text)';
        }
        $lines = ['Glossary (source term => translation):'];
        foreach ($pairs as $source => $target) {
            $lines[] = "{$source} => {$target}";
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param string $locale Locale
     * @return string
     */
    private function name(string $locale): string
    {
        return Locale::getDisplayName($locale, 'en') ?: $locale;
    }
}
