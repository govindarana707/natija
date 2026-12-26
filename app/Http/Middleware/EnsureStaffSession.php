<?php

namespace App\Http\Middleware;

use App\Authorization\StaffPermissions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $version = $request->session()->get('staff_auth_version');
        $unsupported = $user && ! StaffPermissions::supported($user);
        if (! is_int($version) || ! $user || $user->status !== 'Active' || $unsupported
            || $version !== $user->auth_version || $user->temporaryPasswordIsExpired()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($unsupported, 403);

            return redirect()->route('preview.login');
        }

        if ($user->must_change_password && ! $request->routeIs('staff.password-required', 'staff.password.edit', 'staff.password.update', 'staff.logout')) {
            return redirect()->route('staff.password-required');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
