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
    /** @var list<string> */
    private const EXEMPT_ROUTES = ['health.ready', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('production.require_https', true)) {
            return $next($request);
        }

        if (! app()->environment('production') || $request->isSecure()) {
            return $next($request);
        }

        if ($request->routeIs(...self::EXEMPT_ROUTES)) {
            return $next($request);
        }

        return redirect()->secure($request->getRequestUri(), 301);
    }
}
