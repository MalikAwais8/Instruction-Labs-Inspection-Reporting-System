<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Request;
use App\Support\Response;

/**
 * HTTP middleware contract.
 */
interface MiddlewareInterface
{
    /**
     * @param callable(Request):Response $next
     */
    public function handle(Request $request, callable $next): Response;
}
