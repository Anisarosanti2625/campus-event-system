<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

/**
 * Contract for HTTP middleware used by the router pipeline.
 */
interface Middleware
{
    public function handle(Request $request, callable $next): Response;
}
