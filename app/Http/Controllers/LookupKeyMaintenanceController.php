<?php

namespace App\Http\Controllers;

use App\Models\SchoolProfile;
use App\Services\Results\LookupIndex;
use App\Services\Results\LookupKeyMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LookupKeyMaintenanceController extends Controller
{
    public function index()
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        $versions = array_keys(app(LookupIndex::class)->keys());
        $active = config('result_lookup.active_version');

        return view('admin.lookup-key-maintenance', compact('versions', 'active') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => 'Lookup security']]);
    }

    public function apply(Request $request, LookupKeyMaintenance $service)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        $data = $request->validate(['mode' => ['required', 'in:pause,rekey,verify,resume'], 'active_version' => ['required', 'string', 'max:40'], 'key_versions' => ['required', 'array', 'min:1', 'max:3'], 'key_versions.*' => ['string', 'distinct', 'max:40'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $outcome = $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), $data);

        return redirect()->route('admin.lookup-keys')->with('lookupSaved', 'Lookup maintenance committed. Coverage: '.$outcome['coverage'].'; created: '.$outcome['created'].'; removed: '.$outcome['removed'].'.');
    }
}
