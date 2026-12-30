<?php

namespace App\Http\Controllers;

use App\Authorization\StaffPermissions;
use App\Http\Requests\StaffLoginRequest;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffSessionController extends Controller
{
    public function create(): View
    {
        return view('portal.login', ['schoolName' => SchoolProfile::find(1)?->name ?? 'NATIJA']);
    }

    public function store(StaffLoginRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $column = str_contains($data['identifier'], '@') ? 'email' : 'username';
        $valid = Auth::guard('web')->attemptWhen([
            $column => $data['identifier'], 'password' => $data['password'], 'status' => 'Active',
        ], fn (User $user): bool => StaffPermissions::eligible($user)
            && ($user->role !== 'Teacher' || $user->teacher()->exists()));

        if (! $valid) {
            throw ValidationException::withMessages(['identifier' => 'The supplied credentials are invalid.']);
        }

        $request->session()->forget(['result_access_token', 'marks_preview']);
        $request->session()->regenerate();
        $request->session()->put('staff_auth_version', $request->user()->auth_version);

        // Never honor an arbitrary intended destination across role/password boundaries.
        return redirect()->route($request->user()->must_change_password ? 'staff.password-required'
            : ($request->user()->role === 'Admin' ? 'admin.dashboard' : 'teacher.dashboard'));
    }

    public function home(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->role === 'Admin' ? 'admin.dashboard' : 'teacher.dashboard');
    }

    public function passwordRequired(Request $request): View|RedirectResponse
    {
        Gate::authorize('updatePassword', $request->user());

        return $request->user()->must_change_password
            ? view('portal.password-required')
            : redirect()->route('staff.home');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('preview.login');
    }
}
