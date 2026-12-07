<?php
declare(strict_types=1);

namespace App\Controller;

use App\Policy\Roles;
use App\Service\Search\UnitOverview;
use Cake\Http\Exception\NotFoundException;

/**
 * A unit's home: its authors, how many documents of each type it owns, and what changed last.
 */
class UnitsController extends AppController
{
    /**
     * @param string $key Unit key
     * @return void
     */
    public function view(string $key): void
    {
        $unit = $this->fetchTable('Units')->find()->where(['Units.key' => $key])->first();
        if ($unit === null) {
            throw new NotFoundException();
        }
        $overview = new UnitOverview($this->policy(), $this->userData());
        $this->set('unit', $unit);
        $this->set('counts', $overview->counts((int)$unit->get('id')));
        $this->set('recent', $overview->recent((int)$unit->get('id')));
        $this->set('authors', $this->userData() === null ? [] : $this->fetchTable('Users')->find()
            ->innerJoinWith('UnitMemberships', fn($q) => $q->where([
                'UnitMemberships.unit_id' => $unit->get('id'),
                'UnitMemberships.role' => Roles::UNIT_INSTRUCTOR,
            ]))
            ->where(['Users.active' => true])
            ->orderByAsc('Users.username')
            ->all()
            ->toList());
    }
}
