<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;

/**
 * The audit log, read-only.
 */
class AuditLogsController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $query = $this->fetchTable('AuditLogs')->find()->contain(['Users'])->orderByDesc('AuditLogs.id');
        foreach (['source', 'foreign_key', 'action', 'user_id'] as $filter) {
            $value = $this->request->getQuery($filter);
            if (is_string($value) && $value !== '') {
                $query->where(["AuditLogs.{$filter}" => $value]);
            }
        }
        $this->set('logs', $this->paginate($query, ['limit' => 50]));
        $sources = $this->fetchTable('AuditLogs')->find()
            ->select(['source'])
            ->distinct(['source'])
            ->orderBy(['source' => 'ASC'])
            ->all()
            ->extract('source')
            ->toList();
        $this->set('sources', $sources);
    }

    /**
     * @param string $id Log id
     * @return void
     */
    public function view(string $id): void
    {
        $log = $this->fetchTable('AuditLogs')->get($id, contain: ['Users']);
        $this->set('log', $log);
        $this->set('changes', json_decode((string)$log->get('changes'), true) ?: []);
    }
}
