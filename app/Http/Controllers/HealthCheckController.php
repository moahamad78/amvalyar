<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

final class HealthCheckController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return $this->respond([
                'status' => 'unauthorized',
                'database' => 'unknown',
            ], 401);
        }

        try {
            DB::select('select 1');
        } catch (Throwable $exception) {
            report($exception);

            return $this->respond([
                'status' => 'unavailable',
                'database' => 'unavailable',
            ], 503);
        }

        return $this->respond([
            'status' => 'ok',
            'database' => 'ok',
        ], 200);
    }

    /**
     * The token is optional so a plain uptime monitor can keep polling the
     * endpoint. As soon as HEALTH_CHECK_TOKEN is set, every caller has to send
     * it as X-Health-Token (or ?token=) and no database detail leaks to an
     * anonymous request.
     */
    private function isAuthorized(Request $request): bool
    {
        $expected = (string) config('health.token', '');

        if ($expected === '') {
            return true;
        }

        $provided = (string) ($request->header('X-Health-Token') ?? $request->query('token', ''));

        return $provided !== '' && hash_equals($expected, $provided);
    }

    /**
     * @param  array<string, string>  $payload
     */
    private function respond(array $payload, int $status): JsonResponse
    {
        return response()
            ->json($payload, $status)
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
