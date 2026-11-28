<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditRepository;
use App\Support\Paginator;

/**
 * Read-only audit trail browser.
 */
final class AuditController extends Controller
{
    public function index()
    {
        $filters = [
            'search'      => trim((string) $this->query('search', '')),
            'action'      => trim((string) $this->query('action', '')),
            'entity_type' => (string) $this->query('entity_type', ''),
            'severity'    => (string) $this->query('severity', ''),
            'from'        => (string) $this->query('from', ''),
            'to'          => (string) $this->query('to', ''),
        ];

        $perPage = 50;
        $page = max(1, (int) $this->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $audit = new AuditRepository();
        $result = $audit->paginate($filters, $perPage, $offset);

        return $this->view('admin/audit/index', [
            'title'      => 'Audit trail',
            'entries'    => $result['items'],
            'paginator'  => new Paginator($result['items'], $result['total'], $perPage, $page),
            'filters'    => $filters,
            'queryString' => http_build_query(array_filter($filters)),
        ]);
    }

    public function show()
    {
        $entry = (new AuditRepository())->find($this->intParam('id'));

        if ($entry === null) {
            return $this->redirect('admin.audit.index');
        }

        $changes = $entry['changes'] ?? null;

        if (is_string($changes) && $changes !== '') {
            $decoded = json_decode($changes, true);
            $changes = is_array($decoded) ? $decoded : ['raw' => $changes];
        }

        return $this->view('admin/audit/show', [
            'title'   => 'Audit entry #' . $entry['id'],
            'entry'   => $entry,
            'changes' => $changes ?? [],
        ]);
    }
}
