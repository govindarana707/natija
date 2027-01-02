<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfigureExamClassRequest;
use App\Http\Requests\ConfigureExamSubjectRequest;
use App\Models\Examination;
use App\Services\Examinations\ConfigureExamination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExaminationConfigurationController extends Controller
{
    public function resultSystem(Request $request, ConfigureExamination $service, string $exam): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('create', Examination::class);
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'result_system' => ['required', 'string', Rule::in(Examination::RESULT_SYSTEMS)],
        ]);
        abort_if(array_diff(array_keys($request->all()), ['_token', '_method', 'expected_revision', 'result_system']), 422);
        $service->resultSystem($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, (int) $data['expected_revision'], $data['result_system']);

        return redirect()->route('admin.examinations.show', ['exam' => $exam, 'tab' => 'settings'])->with('examSaved', 'Result system updated.');
    }

    public function addClass(ConfigureExamClassRequest $request, ConfigureExamination $service, string $exam): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->addClass($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, $request->validated());

        return redirect()->route('admin.examinations.show', ['exam' => $exam, 'tab' => 'classes'])->with('examSaved', 'Examination class added.');
    }

    public function subject(ConfigureExamSubjectRequest $request, ConfigureExamination $service, string $exam, string $examClass, ?string $subject = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->subject($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, (int) $examClass, $subject === null ? null : (int) $subject, $request->validated());

        return redirect()->route('admin.examinations.show', ['exam' => $exam, 'tab' => 'subjects', 'exam_class_id' => $examClass])->with('examSaved', 'Subject configuration saved.');
    }
}
