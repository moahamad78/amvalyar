<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Readiness endpoint token
    |--------------------------------------------------------------------------
    |
    | /health/ready reveals whether the database is reachable. Leave the token
    | empty to keep the endpoint public for an uptime monitor, or set
    | HEALTH_CHECK_TOKEN and send it as X-Health-Token (or ?token=).
    |
    */
    'token' => env('HEALTH_CHECK_TOKEN'),
];
