<?php
declare(strict_types=1);

namespace App\View;

use Cake\View\View;

/**
 * Application view: Bootstrap 5 form templates and the app helpers.
 *
 * @property \App\View\Helper\UiHelper $Ui
 * @property \App\View\Helper\AccessHelper $Access
 * @property \App\View\Helper\CompetencyHelper $Competency
 * @property \App\View\Helper\ContentHelper $Content
 */
class AppView extends View
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        $this->addHelper('Form', ['templates' => 'bootstrap_form']);
        $this->addHelper('Paginator', ['templates' => 'bootstrap_paginator']);
        $this->addHelper('Ui');
        $this->addHelper('Access');
        $this->addHelper('Competency');
        $this->addHelper('Content');
        $this->addHelper('CakeDC/Users.User');
        $this->addHelper('CakeDC/Users.AuthLink');
    }
}
