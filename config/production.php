<?php

declare(strict_types=1);

return [
    'require_https' => env('PRODUCTION_REQUIRE_HTTPS', true),
    'require_secure_session_cookie' => env('PRODUCTION_REQUIRE_SECURE_SESSION_COOKIE', true),
    'disallowed_database_connections' => ['sqlite'],
    /*
     * این پروژه هیچ Job یا ShouldQueue ای ندارد؛ صف sync برای همان مقدار
     * کاری درست است. فقط null (دورریختن بی‌صدا) غیرمجاز می‌ماند تا readiness
     * الکی قرمز نشود.
     */
    'disallowed_queue_connections' => ['null'],
    'disallowed_cache_stores' => ['array', 'null'],
    'disallowed_session_drivers' => ['array'],
];