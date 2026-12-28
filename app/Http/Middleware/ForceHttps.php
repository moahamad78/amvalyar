<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the HTTPS requirement that ProductionReadinessService only reports.
 *
 * Caddy already redirects browsers, but a proxy, a direct container call or a
 * misconfigured balancer could still serve session cookies and forms over
 * plain HTTP. Health endpoints stay reachable over HTTP for local monitors.
 */
final class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        $mustRedirect = app()->environment('production')
            && config('production.require_https', true)
            && ! $request->isSecure()
            && ! $request->routeIs('health', 'health.ready', 'up');

        if (! $mustRedirect) {
            return $next($request);
        }

        return redirect()->secure($request->getRequestUri(), 301);
    }
}
