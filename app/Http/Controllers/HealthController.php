<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Database;

/**
 * Liveness probe. Exposes no secrets.
 */
final class HealthController extends Controller
{
    public function index()
    {
        $database = ['status' => 'ok', 'version' => null, 'latency_ms' => null];

        $started = microtime(true);

        try {
            $database['version'] = Database::version();
            $database['latency_ms'] = round((microtime(true) - $started) * 1000, 2);
        } catch (\Throwable $e) {
            $database['status'] = 'error';
            $database['latency_ms'] = round((microtime(true) - $started) * 1000, 2);
        }

        $payload = [
            'status'    => $database['status'] === 'ok' ? 'ok' : 'degraded',
            'app'       => (string) config('app.name', 'ITLab Inspection System'),
            'version'   => (string) config('app.version', '1.0.0'),
            'php'       => PHP_VERSION,
            'timezone'  => (string) config('app.timezone', 'Asia/Karachi'),
            'database'  => $database,
            'timestamp' => gmdate('c'),
        ];

        return $this->json($payload, $database['status'] === 'ok' ? 200 : 503);
    }
}
