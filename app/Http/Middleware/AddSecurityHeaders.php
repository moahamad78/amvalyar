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
         * 'unsafe-inline' برای اسکریپت و استایل لازم است چون ویوهای اسکریپت
         * درون‌خطی دارند؛ با این حال منبع خارجی، iframe، object و base جعل‌شده
         * بسته می‌شود.
         */
        $scriptSrc = "'self' 'unsafe-inline'";
        $styleSrc = "'self' 'unsafe-inline'";
        $imgSrc = "'self' data: blob:";
        $fontSrc = "'self' data:";
        $connectSrc = "'self'";

        /*
         * در حالت local، Vite فایل‌ها را از درگاه ۵۱۷۳ سرو می‌کند. بدون این
         * استثنا خود CSP همان اسکریپت و استایل صفحه را بلاک می‌کند و هنگام
         * بازبینی محلی، سایت بی‌استایل دیده می‌شود. در production فایل hot
         * وجود ندارد و این شاخه هرگز فعال نمی‌شود.
         */
        $viteOrigin = $this->viteDevServerOrigin();

        if ($viteOrigin !== null) {
            $scriptSrc .= ' '.$viteOrigin;
            $styleSrc .= ' '.$viteOrigin;
            $imgSrc .= ' '.$viteOrigin;
            $fontSrc .= ' '.$viteOrigin;
            $connectSrc .= ' '.$viteOrigin.' '.preg_replace('#^http#', 'ws', $viteOrigin);
        }

        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src {$scriptSrc}; style-src {$styleSrc}; img-src {$imgSrc}; font-src {$fontSrc}; connect-src {$connectSrc}; media-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'"
        );

        if ($request->isSecure() && app()->environment('production')) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }

    /**
     * Origin of the running Vite dev server, taken from the hot file Laravel's
     * Vite plugin writes. Returns null outside local/development or when the
     * file is missing or malformed.
     */
    private function viteDevServerOrigin(): ?string
    {
        static $origin = false;

        if ($origin !== false) {
            return $origin;
        }

        $origin = null;

        if (app()->environment('production')) {
            return $origin;
        }

        $hotFile = public_path('hot');

        if (! is_file($hotFile)) {
            return $origin;
        }

        $url = trim((string) file_get_contents($hotFile));

        if (preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?$#', $url) !== 1) {
            return $origin;
        }

        return $origin = rtrim($url, '/');
    }
}
