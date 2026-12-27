<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Services\Examinations\ExaminationRoster;
use App\Services\Examinations\ExaminationScheduling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExaminationWorkflowController extends Controller
{
    public function schedule(Request $request, string $exam, string $class, ExaminationScheduling $service)
    {
        $this->guard();
        $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'schedule_revision' => ['required', 'integer', 'min:0'], 'exam_subject_id' => ['required', 'integer', 'min:1'], 'starts_at' => ['required', 'date_format:Y-m-d\TH:i:s'], 'ends_at' => ['required', 'date_format:Y-m-d\TH:i:s', 'after:starts_at'], 'location' => ['nullable', 'string', 'max:150'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->save($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, (int) $class, $data);

        return redirect()->route('admin.examinations.workflow', [$exam, $class])->with('workflowSaved', 'Schedule saved after applicable-student conflict validation.');
    }

    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('viewAny', Examination::class);
    }

    public function show(Request $request, string $exam, string $class)
    {
        $this->guard();
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'subjects_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $exam = Examination::findOrFail($exam);
        $class = $exam->examClasses()->whereKey($class)->firstOrFail();
        $participants = $class->participants()->with('currentSymbol:id,participant_id,symbol')->orderBy('student_id')->orderBy('id')->paginate(25)->appends($filters);
        abort_if($participants->currentPage() > $participants->lastPage(), 404);
        $subjects = $class->examSubjects()->with('schedule')->orderBy('code_snapshot')->orderBy('id')->paginate(25, ['*'], 'subjects_page')->appends($filters);
        abort_if($subjects->currentPage() > $subjects->lastPage(), 404);

        return view('admin.examination-workflow', compact('exam', 'class', 'participants', 'subjects') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function roster(Request $request, string $exam, string $class, ExaminationRoster $service)
    {
        $this->guard();
        $data = $request->validate(['action' => ['required', Rule::in(['prepare', 'exclude', 'restore', 'finalize'])], 'expected_revision' => ['required', 'integer', 'min:1'], 'roster_revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'participant_id' => ['required_if:action,exclude,restore', 'nullable', 'integer', 'min:1']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, (int) $class, $data);

        return redirect()->route('admin.examinations.workflow', [$exam, $class])->with('workflowSaved', 'Roster operation recorded.');
    }
}
