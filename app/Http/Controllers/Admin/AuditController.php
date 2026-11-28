<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditRepository;
use App\Services\AuditService;
use App\Services\PermissionService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

/**
 * Audit trail browser with a system-administrator-only cleanup action.
 */
final class AuditController extends Controller
{
    private const PURGE_OPTIONS = [
        '1_week'  => ['days' => 7, 'label' => 'Older than 1 week'],
        '2_weeks' => ['days' => 14, 'label' => 'Older than 2 weeks'],
        '3_weeks' => ['days' => 21, 'label' => 'Older than 3 weeks'],
        '4_weeks' => ['days' => 28, 'label' => 'Older than 4 weeks'],
        'all'     => ['days' => 0, 'label' => 'All entries'],
    ];

    private function isSystemAdministrator(): bool
    {
        $user = $this->user();

        return $user !== null && (PermissionService::isOwner($user) || $this->can('system.config'));
    }

    /**
     * @return array<string,string>
     */
    private function purgeOptionLabels(): array
    {
        $labels = [];

        foreach (self::PURGE_OPTIONS as $value => $option) {
            $labels[$value] = $option['label'];
        }

        return $labels;
    }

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
            'title'        => 'Audit trail',
            'entries'      => $result['items'],
            'paginator'    => new Paginator($result['items'], $result['total'], $perPage, $page),
            'filters'      => $filters,
            'queryString'  => http_build_query(array_filter($filters)),
            'canPurge'     => $this->isSystemAdministrator(),
            'purgeOptions' => $this->purgeOptionLabels(),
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

    public function purge()
    {
        if (!$this->isSystemAdministrator()) {
            throw new HttpException(403, 'Only a system administrator can purge audit entries.');
        }

        $choice = (string) $this->post('range', '');

        if (!isset(self::PURGE_OPTIONS[$choice])) {
            Session::flash('error', 'Choose a valid audit cleanup range.');

            return $this->redirect('admin.audit.index');
        }

        $option = self::PURGE_OPTIONS[$choice];
        $label = (string) $option['label'];
        $days = (int) $option['days'];

        $deleted = Database::transaction(function () use ($choice, $label, $days): int {
            $count = (new AuditRepository())->purge($days);

            AuditService::log(
                'audit.purge',
                'audit_logs',
                null,
                'Purged ' . $count . ' audit entries (' . $label . ').',
                ['range' => $choice, 'deleted' => $count],
                'security'
            );

            return $count;
        });

        Session::flash(
            'success',
            $deleted === 1
                ? '1 audit entry deleted.'
                : $deleted . ' audit entries deleted.'
        );

        return $this->redirect('admin.audit.index');
    }
}
