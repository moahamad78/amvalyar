<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Modules\Core\Application\Security\Repositories\LoginSessionRepositoryInterface;
use Modules\Core\Domain\Security\ValueObjects\SessionId;

final class EnsureActiveLoginSession
{
    private const TOUCH_INTERVAL_SECONDS = 300;

    public function __construct(
        private LoginSessionRepositoryInterface $sessionRepository
    ) {
    }

    public function handle(
        Request $request,
        Closure $next
    ): Response|RedirectResponse {
        $sessionId = $request->session()->get(
            'domain_session_id'
        );

        if (
            !is_string($sessionId)
            || trim($sessionId) === ''
        ) {
            return redirect()
                ->route('login')
                ->withErrors([
                    'username' => 'لطفاً ابتدا وارد حساب کاربری شوید.',
                ]);
        }

        try {
            $session = $this->sessionRepository->findById(
                SessionId::fromString($sessionId)
            );
        } catch (\Throwable) {
            $session = null;
        }

        if (
            $session === null
            || !$session->isActive()
            || !$request->user()?->isActive()
            || $session->userId()->value() !== (int) $request->user()?->id
        ) {
            \Illuminate\Support\Facades\Auth::logout();
            $request->session()->forget([
                'domain_session_id',
                'domain_user_id',
            ]);
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'username' => 'نشست شما معتبر نیست. لطفاً دوباره وارد شوید.',
                ]);
        }

        /*
         * به‌روزرسانی زمان فعالیت در هر درخواست یعنی یک UPDATE برای هر
         * درخواست. با آستانهٔ پنج دقیقه، فعالیت نشست دقیق می‌ماند ولی جدول
         * sessions و دیسک سرور زیر بار نمی‌رود.
         */
        if (
            time() - $session->lastActivityAt()->getTimestamp()
            >= self::TOUCH_INTERVAL_SECONDS
        ) {
            $session->touch();

            $this->sessionRepository->save($session);
        }

        $request->attributes->set('active_login_session_verified', true);
        return $next($request);
    }
}
