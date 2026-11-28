<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Login attempt telemetry used for throttling and security reporting.
 */
final class LoginAttemptRepository
{
    public function record(string $identifier, ?int $userId, string $ip, string $userAgent, bool $successful): void
    {
        Database::execute(
            'INSERT INTO login_attempts (identifier, user_id, ip_address, user_agent, was_successful, attempted_at)
             VALUES (:identifier, :user_id, :ip, :agent, :successful, NOW(6))',
            [
                'identifier' => substr($identifier, 0, 190),
                'user_id'    => $userId,
                'ip'         => $ip,
                'agent'      => substr($userAgent, 0, 255),
                'successful' => $successful ? 1 : 0,
            ]
        );
    }

    /**
     * Number of recent failures for an identifier (email) within the window.
     */
    public function recentFailures(string $identifier, int $windowMinutes): int
    {
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM login_attempts
             WHERE identifier = :identifier AND was_successful = 0 AND attempted_at >= :since',
            ['identifier' => $identifier, 'since' => gmdate('Y-m-d H:i:s', time() - $windowMinutes * 60)]
        );
    }

    /**
     * Number of recent failures from an IP address within the window.
     */
    public function recentFailuresFromIp(string $ip, int $windowMinutes): int
    {
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = :ip AND was_successful = 0 AND attempted_at >= :since',
            ['ip' => $ip, 'since' => gmdate('Y-m-d H:i:s', time() - $windowMinutes * 60)]
        );
    }

    public function clearFailures(string $identifier): void
    {
        Database::execute(
            'DELETE FROM login_attempts WHERE identifier = :identifier AND was_successful = 0',
            ['identifier' => $identifier]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function recent(int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT identifier, ip_address, was_successful, attempted_at FROM login_attempts
             ORDER BY attempted_at DESC LIMIT :limit',
            ['limit' => $limit]
        );
    }
}
