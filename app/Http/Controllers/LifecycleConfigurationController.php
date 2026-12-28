<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\ClassOffering;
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
        $data = $request->validate(['offering_id' => ['nullable', 'integer', 'min:1']]);
        $offerings = ClassOffering::with('session', 'schoolClass')->orderByDesc('session_id')->orderBy('id')->paginate(25);
        $offering = isset($data['offering_id']) ? ClassOffering::with('session', 'schoolClass', 'progressionPolicy.rules', 'yearEndPlan.exams', 'examClasses.examination')->findOrFail($data['offering_id']) : null;
        $classes = SchoolClass::where('is_active', 1)->orderBy('id')->limit(500)->get(['id', 'name']);

        return view('admin.lifecycle-configuration', compact('offerings', 'offering', 'classes') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function store(Request $request, LifecycleConfiguration $service)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        $data = $request->validate([
            'kind' => ['required', 'in:progression,year_end'], 'offering_id' => ['required', 'integer', 'min:1'], 'expected_revision' => ['required', 'integer', 'min:1'], 'confirmed' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:500'],
            'rules' => ['required_if:kind,progression', 'array', 'min:1', 'max:500'], 'rules.*' => ['array:class_id,next_class_id,is_final_class'], 'rules.*.class_id' => ['required', 'integer', 'distinct', 'min:1'], 'rules.*.next_class_id' => ['nullable', 'integer', 'min:1'], 'rules.*.is_final_class' => ['required', 'boolean'],
            'exam_class_ids' => ['required_if:kind,year_end', 'array', 'min:1', 'max:100'], 'exam_class_ids.*' => ['integer', 'distinct', 'min:1'], 'final_exam_class_id' => ['required_if:kind,year_end', 'integer', 'min:1'],
        ]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->approve($request->user()->id, $request->session()->get('staff_auth_version'), $data);

        return redirect()->route('admin.lifecycle-configuration', ['offering_id' => $data['offering_id']])->with('configurationSaved', 'Immutable configuration version approved. No students were changed.');
    }
}
