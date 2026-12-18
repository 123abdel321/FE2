<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class PanelAdmin
{
    public function handle($request, Closure $next)
    {
        $user = Auth::user();

        if (!$user || !in_array(strtolower($user->email), config('apidian.panel_admins'), true)) {
            Auth::logout();
            $request->session()->invalidate();

            abort(403, 'Este usuario no tiene acceso al panel.');
        }

        return $next($request);
    }
}
