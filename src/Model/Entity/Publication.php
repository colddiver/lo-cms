<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * A generated manual of a course: its type, release, language and file, with the documents that
 * went into it (`publication_items`, the bill of material).
 *
 * @property int $id
 * @property int $course_id
 * @property string $type
 * @property string $release
 * @property string $locale
 * @property string $stored_name
 * @property int $size
 * @property int $pages
 * @property list<string>|null $warnings
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \App\Model\Entity\Course|null $course
 * @property list<\Cake\Datasource\EntityInterface> $publication_items
 */
class Publication extends Entity
{
    public const INSTRUCTOR = 'instructor';
    public const REFERENCE = 'reference';
    public const WORKBOOK = 'workbook';
    public const TYPES = [self::INSTRUCTOR, self::REFERENCE, self::WORKBOOK];

    public const DRAFT = 'draft';
    public const OFFICIAL = 'official';
    public const RELEASES = [self::DRAFT, self::OFFICIAL];

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['*' => false];

    /**
     * Names of the manuals, in the current language.
     *
     * @return array<string, string>
     */
    public static function typeNames(): array
    {
        return [
            self::INSTRUCTOR => __('Instructor Manual'),
            self::REFERENCE => __('Reference Manual'),
            self::WORKBOOK => __('Learner Workbook'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function releaseNames(): array
    {
        return [self::DRAFT => __('Draft'), self::OFFICIAL => __('Official release')];
    }

    /**
     * @return bool
     */
    public function isDraft(): bool
    {
        return $this->release === self::DRAFT;
    }
}
