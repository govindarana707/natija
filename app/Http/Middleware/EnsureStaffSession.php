<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->status !== 'Active' || ! in_array($user->role, ['Admin', 'Teacher'], true)
            || $request->session()->get('staff_auth_version') !== $user->auth_version) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('preview.login');
        }

        if ($user->must_change_password && ! $request->routeIs('staff.password-required', 'staff.logout')) {
            return redirect()->route('staff.password-required');
        }

        return $next($request);
    }
}
