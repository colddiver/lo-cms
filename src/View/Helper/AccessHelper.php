<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Policy\AccessPolicy;
use Cake\View\Helper;

/**
 * The access policy for the signed-in user, so views hide what the user may not do.
 */
class AccessHelper extends Helper
{
    private ?AccessPolicy $policy = null;

    /**
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        $identity = $this->getView()->getRequest()->getAttribute('identity');
        if ($identity === null) {
            return null;
        }
        $data = $identity->getOriginalData();

        return is_array($data) ? $data : (method_exists($data, 'toArray') ? $data->toArray() : null);
    }

    /**
     * @return \App\Policy\AccessPolicy
     */
    public function policy(): AccessPolicy
    {
        return $this->policy ??= new AccessPolicy();
    }

    /**
     * @return bool
     */
    public function isAdmin(): bool
    {
        return $this->policy()->isAdmin($this->user());
    }

    /**
     * @return bool
     */
    public function signedIn(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Whether the user may edit the hierarchy and competency tables.
     *
     * @return bool
     */
    public function canManageCompetencies(): bool
    {
        return $this->policy()->canManageCompetencies($this->user());
    }

    /**
     * Whether the user sees learning activities and exams (instructors of a unit, publishers,
     * administrators).
     *
     * @return bool
     */
    public function seesInstructorDocuments(): bool
    {
        return $this->policy()->readableUnits($this->user()) !== [];
    }
}
