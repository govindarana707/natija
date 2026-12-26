<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeStaffPasswordRequest;
use App\Services\Staff\PasswordLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StaffPasswordController extends Controller
{
    public function edit(Request $request): View
    {
        Gate::authorize('updatePassword', $request->user());

        return view('portal.password-required');
    }

    public function update(ChangeStaffPasswordRequest $request, PasswordLifecycle $lifecycle): RedirectResponse
    {
        $user = $lifecycle->change($request->user()->id, $request->session()->get('staff_auth_version'),
            $request->validated('current_password'), $request->validated('password'));
        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('staff_auth_version', $user->auth_version);

        return redirect()->route('staff.home')->with('status', 'Password changed. Previous sessions have been revoked.');
    }
}
