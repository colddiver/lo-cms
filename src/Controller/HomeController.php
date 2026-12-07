<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Search\UnitOverview;

/**
 * Home page: the courseware the reader can open, by type and by unit, and what changed last.
 */
class HomeController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $overview = new UnitOverview($this->policy(), $this->userData());
        $mayRead = $this->userData() !== null || $this->policy()->guestsAllowed();
        $this->set('mayRead', $mayRead);
        $this->set('counts', $mayRead ? $overview->counts(null) : []);
        $this->set('recent', $mayRead ? $overview->recent(null, 8) : []);
        $this->set('units', $this->fetchTable('Units')->find()->orderBy(['sort_order' => 'ASC'])->all());
    }
}
