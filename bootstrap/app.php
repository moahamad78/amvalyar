<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureActiveLoginSession;
use App\Http\Middleware\EnsureCompanySubscription;
use App\Http\Middleware\EnsureCompanyFeatureAccess;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\WorkspaceRequestSupport;
use App\Support\UserFacingErrorMessages;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        /*
         * فقط واسط‌های داخلی Docker اجازهٔ تعیین IP و پروتکل کلاینت را دارند.
         * با «*» هر درخواست مستقیم می‌توانست X-Forwarded-For را جعل کند و
         * throttle و لاگ‌های حسابرسی را بی‌اثر کند.
         */
        $middleware->trustProxies(at: [
            '127.0.0.1',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ]);

        $middleware->append(AddSecurityHeaders::class);
        $middleware->append(ForceHttps::class);

        $middleware->appendToGroup(
            'web',
            EnsureCompanySubscription::class
        );
        $middleware->appendToGroup(
            'web',
            EnsureCompanyFeatureAccess::class
        );
        $middleware->appendToGroup('web', WorkspaceRequestSupport::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureWorkspaceAccess::class);
        $middleware->alias([
            'active.session' => EnsureActiveLoginSession::class,
            'permission' => EnsurePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            $translated = UserFacingErrorMessages::translateErrors($exception->errors());
            if ($translated === $exception->errors()) {
                return null;
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                ->withErrors($translated);
        });
    })
    ->create();
