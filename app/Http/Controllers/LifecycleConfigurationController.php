<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Services\Academic\LifecycleConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LifecycleConfigurationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        $data = $request->validate(['class_id' => ['nullable', 'integer', 'min:1']]);
        $classes = SchoolClass::with('session')->orderByDesc('session_id')->orderBy('display_order')->paginate(25);
        $schoolClass = isset($data['class_id']) ? SchoolClass::with('examClasses.examination', 'examClasses.currentPublication')->findOrFail($data['class_id']) : null;

        return view('admin.lifecycle-configuration', compact('classes', 'schoolClass') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function store(Request $request, LifecycleConfiguration $service)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        $data = $request->validate(['class_id' => ['required', 'integer', 'min:1'], 'progression_exam_class_id' => ['nullable', 'integer', 'min:1'], 'is_final_class' => ['required', 'boolean'], 'expected_revision' => ['required', 'integer', 'min:1'], 'confirmed' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:500']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]), 422);
        $service->approve($request->user()->id, $request->session()->get('staff_auth_version'), $data);

        return redirect()->route('admin.lifecycle-configuration', ['class_id' => $data['class_id']])->with('configurationSaved','Class progression source saved.');
    }
}
