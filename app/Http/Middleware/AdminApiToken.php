<?php

namespace App\Http\Middleware;

use Closure;

class AdminApiToken
{
    public function handle($request, Closure $next)
    {
        $expected = (string) config('apidian.admin_token');
        $given = (string) ($request->bearerToken() ?: $request->header('X-Admin-Token'));

        if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
            return response()->json([
                'success' => false,
                'message' => 'No autorizado.',
            ], 403);
        }

        return $next($request);
    }
}
