<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditRepository;
use App\Support\Session;

/**
 * Audit trail writer.
 *
 * Audit rows are written inside the same transaction as the change they
 * describe, so an audit entry can never exist without its action.
 */
final class AuditService
{
    private static ?AuditRepository $repository = null;

    public static function repository(): AuditRepository
    {
        if (self::$repository === null) {
            self::$repository = new AuditRepository();
        }

        return self::$repository;
    }

    /**
     * @param array<string,mixed> $changes
     */
    public static function log(
        string $action,
        ?string $entityType = null,
        $entityId = null,
        ?string $summary = null,
        array $changes = [],
        string $severity = 'info',
        ?array $actor = null
    ): int {
        $actor = $actor ?? self::currentActor();

        return self::repository()->log([
            'actor_id'     => $actor['id'] ?? null,
            'actor_name'   => $actor['name'] ?? null,
            'actor_role'   => $actor['role'] ?? null,
            'action'       => $action,
            'entity_type'  => $entityType,
            'entity_id'    => $entityId,
            'entity_label' => $summary,
            'severity'     => $severity,
            'summary'      => $summary,
            'changes'      => $changes,
            'ip_address'   => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent'   => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'request_id'   => Session::get('request_id'),
        ]);
    }

    /**
     * Security events (failed logins, blocked escalations) are logged with
     * severity "security" so they can be reviewed separately.
     *
     * @param array<string,mixed> $changes
     */
    public static function security(string $action, ?string $summary = null, array $changes = []): int
    {
        return self::log($action, 'security', null, $summary, $changes, 'security');
    }

    /**
     * @return array<string,mixed>
     */
    private static function currentActor(): array
    {
        $user = \App\Support\Container::get('auth.user');

        if (!is_array($user)) {
            return [];
        }

        $roles = $user['role_codes'] ?? [];

        return [
            'id'   => $user['id'] ?? null,
            'name' => $user['full_name'] ?? null,
            'role' => is_array($roles) && $roles !== [] ? implode(',', $roles) : null,
        ];
    }
}
