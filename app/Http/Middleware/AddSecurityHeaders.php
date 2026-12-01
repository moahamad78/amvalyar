<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        /*
         * هر پاسخ یک کاربر واردشده محرمانه است، نه فقط مسیرهایی که
         * EnsureActiveLoginSession را در فهرست میدل‌ور دارند.
         */
        $routeMiddleware = $request->route()?->gatherMiddleware() ?? [];
        $isPrivate = $request->user() !== null
            || in_array(EnsureActiveLoginSession::class, $routeMiddleware, true);

        if ($isPrivate) {
            $response->headers->set('Cache-Control', 'no-store, private, max-age=0, must-revalidate');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $cameraAllowed = $request->routeIs('asset-scanner.index', 'stocktakes.show');
        $response->headers->set(
            'Permissions-Policy',
            ($cameraAllowed ? 'camera=(self)' : 'camera=()').', microphone=(), geolocation=(), payment=(), usb=()'
        );

        /*
         * 'unsafe-inline' برای اسکریپت و استایل لازم است چون ویوها اسکریپت
         * درون‌خطی دارند؛ با این حال منبع خارجی، iframe، object و base جعل‌شده
         * بسته می‌شود.
         */
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; media-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'"
        );

        if ($request->isSecure() && app()->environment('production')) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }
}
