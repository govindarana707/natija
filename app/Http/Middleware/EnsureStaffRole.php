<?php

namespace App\Http\Middleware;

use App\Authorization\StaffPermissions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $ability = StaffPermissions::PORTALS[$role] ?? null;
        abort_unless($ability, 403);
        Gate::authorize($ability);

        return $next($request);
    }
}
