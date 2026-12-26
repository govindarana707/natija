<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProvisionStaffAccountRequest;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Staff\IssuedStaffCredential;
use App\Services\Staff\StaffAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffAccountController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $accounts = User::query()->when($filters['search'] ?? null, function ($query, $search) {
            $query->where(fn ($q) => $q->where('username', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'));
        })->orderBy('id')->paginate(20)->withQueryString();
        $preview = ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA',
            'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not configured'];

        return view('staff.accounts', compact('accounts', 'preview'));
    }

    public function store(ProvisionStaffAccountRequest $request, StaffAccounts $accounts): Response
    {
        return $this->credentials($accounts->provision($request->user()->id,
            $request->session()->get('staff_auth_version'), $request->validated()));
    }

    public function reset(Request $request, int $user, StaffAccounts $accounts): Response
    {
        $credential = $accounts->reset($request->user()->id, $request->session()->get('staff_auth_version'), $user);
        if ($user === $request->user()->id) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->credentials($credential);
    }

    public function status(Request $request, int $user, StaffAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'string', Rule::in(['Active', 'Disabled'])]]);
        $updated = $accounts->status($request->user()->id, $request->session()->get('staff_auth_version'), $user, $data['status']);
        if ($user === $request->user()->id && $updated->status === 'Disabled') {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('preview.login');
        }

        return redirect()->route('staff.accounts')->with('status', 'Account status updated. Previous sessions were revoked.');
    }

    private function credentials(IssuedStaffCredential $credential): Response
    {
        return response()->view('staff.credentials', compact('credential'))->withHeaders([
            'Cache-Control' => 'no-store, private, max-age=0', 'Pragma' => 'no-cache',
            'Expires' => '0', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
