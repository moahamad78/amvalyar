<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$permissions
    ): Response {
        $user = $request->user();

        if (
            $user === null
        ) {
            abort(401);
        }

        $permissions = array_values(array_filter($permissions, fn (string $name): bool => $name !== ''));

        if (
            $permissions !== []
            && ! $user->hasAnyPermission(
                $permissions
            )
        ) {
            abort(403);
        }

        return $next($request);
    }
}
