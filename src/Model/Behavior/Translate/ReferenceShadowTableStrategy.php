<?php
declare(strict_types=1);

namespace App\Model\Behavior\Translate;

use Cake\Collection\CollectionInterface;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Behavior\Translate\ShadowTableStrategy;

/**
 * Shadow table strategy where the main table holds each record's reference
 * language and the shadow table every other language.
 *
 * Rows read in a locale that has no translation fall back to the reference
 * text and are flagged `_untranslated` so views can mark them.
 */
class ReferenceShadowTableStrategy extends ShadowTableStrategy
{
    /**
     * @inheritDoc
     */
    protected function rowMapper(CollectionInterface $results, string $locale): CollectionInterface
    {
        $results = $results->map(function ($row) use ($locale) {
            if ($row === null) {
                return $row;
            }
            // Already mapped: the formatter of an association joined two levels down (learning
            // object, competency, verb) runs twice, the second time with the translation gone.
            if (empty($row['translation']) && isset($row['_locale'], $row['_untranslated'])) {
                return $row;
            }
            $reference = $row['reference_locale'] ?? null;
            $untranslated = empty($row['translation']) && $reference !== null && $reference !== $locale;
            $row['_untranslated'] = $untranslated;
            if ($row instanceof EntityInterface) {
                $row->setDirty('_untranslated', false);
            }

            return $row;
        });

        return parent::rowMapper($results, $locale);
    }
}
