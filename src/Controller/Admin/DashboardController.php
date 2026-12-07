<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;

/**
 * Administration home.
 */
class DashboardController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $this->set('counts', [
            'users' => $this->fetchTable('Users')->find()->count(),
            'units' => $this->fetchTable('Units')->find()->count(),
            'languages' => $this->fetchTable('Languages')->find()->where(['active' => true])->count(),
            'verbs' => $this->fetchTable('Verbs')->find()->count(),
            'environments' => $this->fetchTable('PerformanceEnvironments')->find()->count(),
            'lookups' => $this->fetchTable('Lookups')->find()->count(),
            'glossary' => $this->fetchTable('GlossaryTerms')->find()->count(),
        ]);
        $this->set('recent', $this->fetchTable('AuditLogs')->find()->contain(['Users'])->orderByDesc('AuditLogs.id')->limit(10)->all());
    }
}
