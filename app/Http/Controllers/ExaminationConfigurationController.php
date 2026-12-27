<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfigureExamClassRequest;
use App\Http\Requests\ConfigureExamSubjectRequest;
use App\Services\Examinations\ConfigureExamination;
use Illuminate\Http\RedirectResponse;

class ExaminationConfigurationController extends Controller
{
    public function addClass(ConfigureExamClassRequest $request, ConfigureExamination $service, string $exam): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->addClass($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, $request->validated());

        return redirect()->route('admin.examinations.show', $exam)->with('examSaved', 'Examination class added.');
    }

    public function subject(ConfigureExamSubjectRequest $request, ConfigureExamination $service, string $exam, string $examClass, ?string $subject = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->subject($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, (int) $examClass, $subject === null ? null : (int) $subject, $request->validated());

        return redirect()->route('admin.examinations.show', ['exam' => $exam, 'exam_class_id' => $examClass])->with('examSaved', 'Subject configuration saved.');
    }
}
