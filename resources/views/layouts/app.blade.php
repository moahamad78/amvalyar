<!DOCTYPE html>

<html lang="fa" dir="rtl">

<head>

    @php
        $brandCompany = auth()->user()?->company;
        $safeBrandColor = static fn (?string $value, string $fallback): string =>
            preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $value) === 1 ? (string) $value : $fallback;
        $brandPrimary = $safeBrandColor($brandCompany?->brand_primary_color, '#111827');
        $brandSecondary = $safeBrandColor($brandCompany?->brand_secondary_color, '#1f2937');
        $brandAccent = $safeBrandColor($brandCompany?->brand_accent_color, '#2563eb');
        $brandSurface = $safeBrandColor($brandCompany?->brand_surface_color, '#f2f5fa');
        $brandLogo = $brandCompany?->brand_logo_path;

        $assetVersion = static fn (string $path): string =>
            is_file(public_path($path)) ? (string) filemtime(public_path($path)) : '1';
    @endphp

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="{{ $brandPrimary }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" href="{{ asset($brandLogo ?: 'branding/amvalyar-mark-original.svg') }}">

    <title>
        @yield('title', 'سامانه مدیریت اموال')
    </title>

    <link href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">

    <style>
        :root {
            --company-primary: {{ $brandPrimary }};
            --company-secondary: {{ $brandSecondary }};
            --company-accent: {{ $brandAccent }};
            --tenant-primary: {{ $brandPrimary }};
            --tenant-secondary: {{ $brandSecondary }};
            --tenant-accent: {{ $brandAccent }};
            --tenant-surface: {{ $brandSurface }};
        }
    </style>

    @include('partials.workspace-theme')

    <link href="{{ asset('css/workspace.css') }}?v={{ $assetVersion('css/workspace.css') }}" rel="stylesheet">

</head>

<body class="app-body">

<script>
window.addEventListener('pageshow', function (event) {
    if (event.persisted) window.location.reload();
});
window.addEventListener('pagehide', function () { document.documentElement.style.visibility = 'hidden'; });
window.addEventListener('pageshow', function (event) {
    if (!event.persisted) document.documentElement.style.visibility = '';
});
</script>

@if(auth()->check())

    @php($currentUser = auth()->user())

    <div class="app-shell">

        @include('partials.app-sidebar')

        <div class="app-main">

            <header class="app-topbar">

                <button
                    type="button"
                    id="sidebarMobileOpen"
                    class="app-icon-button sidebar-mobile-toggle"
                    aria-label="باز کردن منو"
                >
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>

                <div class="app-topbar-heading">
                    <span class="app-topbar-eyebrow">
                        {{ $currentUser->isSuperAdmin() ? 'مدیر کل سامانه' : ($currentUser->company?->name ?? 'اموال‌یار') }}
                    </span>

                    <h1 class="app-topbar-title">
                        @yield('title', 'داشبورد')
                    </h1>
                </div>

                <div class="app-topbar-actions">

                    <a
                        href="{{ route('dashboard') }}"
                        class="app-icon-button"
                        title="داشبورد"
                        aria-label="داشبورد"
                    >
                        <i class="bi bi-grid-1x2" aria-hidden="true"></i>
                    </a>

                    @if(\Illuminate\Support\Facades\Route::has('task-center.index'))
                        <a
                            href="{{ route('task-center.index') }}"
                            class="app-icon-button"
                            title="کارهای من"
                            aria-label="کارهای من"
                        >
                            <i class="bi bi-check2-square" aria-hidden="true"></i>
                        </a>
                    @endif

                    <div class="app-user-chip">
                        <span class="app-user-avatar" aria-hidden="true">{{ mb_substr((string) $currentUser->name, 0, 1) }}</span>

                        <span class="app-user-meta">
                            <strong>{{ $currentUser->name }}</strong>
                            <small>
                                {{ $currentUser->isSuperAdmin() ? 'مدیر کل سامانه' : ($currentUser->company?->name ?? 'بدون شرکت') }}
                            </small>
                        </span>
                    </div>

                    <form method="POST" action="{{ route('logout') }}" style="margin:0;" data-confirm="از حساب کاربری خارج می‌شوید؟">
                        @csrf

                        <button type="submit" class="app-logout-button">
                            <i class="bi bi-box-arrow-left" aria-hidden="true"></i>
                            <span>خروج</span>
                        </button>
                    </form>

                </div>

            </header>

            <main class="app-content">

                @if(session('success') || session('error') || $errors->any())

                    <div class="app-flash-stack">

                        @if(session('success'))
                            <div class="app-flash app-flash-success" role="status">
                                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                <div>{{ session('success') }}</div>
                            </div>
                        @endif

                        @if(session('error'))
                            <div class="app-flash app-flash-error" role="alert">
                                <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                                <div>{{ session('error') }}</div>
                            </div>
                        @endif

                        @if($errors->any())
                            <div class="app-flash app-flash-error" role="alert">
                                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                                <div>
                                    <strong>لطفاً خطاهای زیر را برطرف کنید:</strong>
                                    <ul>
                                        @foreach($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        @endif

                    </div>

                @endif

                @yield('content')

                <footer class="app-footer">
                    <span>اموال‌یار — سامانهٔ یکپارچهٔ مدیریت اموال سازمانی</span>
                    <span>نسخهٔ {{ config('app.version', '۱.۰') }}</span>
                </footer>

            </main>

        </div>

    </div>

@else

    <main class="app-content">
        @yield('content')
    </main>

@endif

<script src="{{ asset('vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('js/workspace.js') }}?v={{ $assetVersion('js/workspace.js') }}"></script>

<script id="pwa-registration">
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('{{ asset('sw.js') }}').catch(() => {}));
}
</script>

</body>

</html>
