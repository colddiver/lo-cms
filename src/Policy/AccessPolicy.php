<?php
declare(strict_types=1);

namespace App\Policy;

use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Record-level access rules, shared by the RBAC `allowed` callbacks
 * (config/permissions.php), controllers, views (hiding buttons) and the
 * publication downloader.
 *
 * Users are plain arrays (the identity's data), as CakeDC/Auth passes them.
 */
class AccessPolicy
{
    use LocatorAwareTrait;

    /**
     * @var array<string, list<int>>
     */
    private array $unitCache = [];

    /**
     * @param array<string, mixed>|null $user User data
     * @return bool
     */
    public function isAdmin(?array $user): bool
    {
        return $user !== null && (!empty($user['is_superuser']) || ($user['role'] ?? null) === Roles::ADMIN);
    }

    /**
     * @param array<string, mixed>|null $user User data
     * @param string ...$roles Global roles
     * @return bool
     */
    public function hasRole(?array $user, string ...$roles): bool
    {
        return $this->isAdmin($user) || ($user !== null && in_array($user['role'] ?? null, $roles, true));
    }

    /**
     * Whether guests (not signed in) may read published material.
     *
     * @return bool
     */
    public function guestsAllowed(): bool
    {
        return (bool)Configure::read('LoCms.guestAccess', false);
    }

    /**
     * Units in which the user is an instructor.
     *
     * @param array<string, mixed>|null $user User data
     * @return list<int>
     */
    public function instructorUnits(?array $user): array
    {
        $id = $user['id'] ?? null;
        if ($id === null) {
            return [];
        }
        if (!isset($this->unitCache[$id])) {
            $this->unitCache[$id] = array_map('intval', $this->fetchTable('UnitMemberships')->find()
                ->select(['unit_id'])
                ->where(['user_id' => $id, 'role' => Roles::UNIT_INSTRUCTOR])
                ->all()
                ->extract('unit_id')
                ->toList());
        }

        return $this->unitCache[$id];
    }

    /**
     * Whether the user is an instructor in at least one of the given units.
     *
     * @param array<string, mixed>|null $user User data
     * @param list<int> $unitIds The record's units
     * @return bool
     */
    public function isInstructorOf(?array $user, array $unitIds): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return (bool)array_intersect($this->instructorUnits($user), array_map('intval', $unitIds));
    }

    /**
     * Edit courseware owned by these units: instructors of one of them.
     *
     * @param array<string, mixed>|null $user User data
     * @param list<int> $unitIds The record's units
     * @return bool
     */
    public function canEditCourseware(?array $user, array $unitIds): bool
    {
        return $this->isInstructorOf($user, $unitIds);
    }

    /**
     * Generate a manual of a course: drafts for instructors of the course's units and publishers,
     * official releases for publishers.
     *
     * @param array<string, mixed>|null $user User data
     * @param string $release draft or official
     * @param list<int> $unitIds The course's units
     * @return bool
     */
    public function canGeneratePublication(?array $user, string $release, array $unitIds): bool
    {
        if ($release === 'official') {
            return $this->canPublishOfficial($user);
        }

        return $this->canEditCourseware($user, $unitIds) || $this->canPublishOfficial($user);
    }

    /**
     * Drafts: whoever may generate them. Official releases: Reference Manuals for everyone who may
     * read, Instructor Manuals and Learner Workbooks for instructors of the course's units (and
     * publishers, who release them).
     *
     * @param array<string, mixed>|null $user User data
     * @param string $type instructor, reference or workbook
     * @param string $release draft or official
     * @param list<int> $unitIds The course's units
     * @return bool
     */
    public function canReadPublication(?array $user, string $type, string $release, array $unitIds): bool
    {
        if ($release !== 'official') {
            return $this->canGeneratePublication($user, 'draft', $unitIds);
        }
        if ($type === 'reference') {
            return $user !== null || $this->guestsAllowed();
        }

        return $this->isInstructorOf($user, $unitIds) || $this->canPublishOfficial($user);
    }

    /**
     * @param array<string, mixed>|null $user User data
     * @return bool
     */
    public function canManageCompetencies(?array $user): bool
    {
        return $this->hasRole($user, Roles::COMPETENCY_MANAGER);
    }

    /**
     * @param array<string, mixed>|null $user User data
     * @return bool
     */
    public function canPublishOfficial(?array $user): bool
    {
        return $this->hasRole($user, Roles::PUBLISHER);
    }

    /**
     * Document types anyone who may read can open (with guests when guest access is on).
     * Learning activities and exams are for instructors of their units.
     */
    public const OPEN_DOCUMENTS = ['ReferenceDocuments', 'LearningObjects', 'Courses', 'Curricula', 'ExternalTrainings', 'StaffingProcesses'];

    /**
     * Whether the user may open a document of this type owned by these units.
     *
     * @param array<string, mixed>|null $user User data
     * @param string $source Table alias
     * @param list<int> $unitIds The document's units
     * @return bool
     */
    public function canReadDocument(?array $user, string $source, array $unitIds): bool
    {
        if (in_array($source, self::OPEN_DOCUMENTS, true)) {
            return $user !== null || $this->guestsAllowed();
        }

        return $this->canReadInstructorContent($user, $unitIds);
    }

    /**
     * Instructor information, learner workbook information, learning activities and exams:
     * instructors of the document's units, publishers and administrators.
     *
     * @param array<string, mixed>|null $user User data
     * @param list<int> $unitIds The document's units
     * @return bool
     */
    public function canReadInstructorContent(?array $user, array $unitIds): bool
    {
        return $this->hasRole($user, Roles::PUBLISHER) || $this->isInstructorOf($user, $unitIds);
    }

    /**
     * Units whose restricted documents the user may list: null for all.
     *
     * @param array<string, mixed>|null $user User data
     * @return list<int>|null
     */
    public function readableUnits(?array $user): ?array
    {
        return $this->hasRole($user, Roles::PUBLISHER) ? null : $this->instructorUnits($user);
    }

    /**
     * Whether the user may create courseware: instructors of at least one unit.
     *
     * @param array<string, mixed>|null $user User data
     * @return bool
     */
    public function canCreateCourseware(?array $user): bool
    {
        return $this->isAdmin($user) || $this->instructorUnits($user) !== [];
    }

    /**
     * Units the user may give a document: all for administrators, else theirs.
     *
     * @param array<string, mixed>|null $user User data
     * @return list<int>|null Null for every unit
     */
    public function assignableUnits(?array $user): ?array
    {
        return $this->isAdmin($user) ? null : $this->instructorUnits($user);
    }
}
