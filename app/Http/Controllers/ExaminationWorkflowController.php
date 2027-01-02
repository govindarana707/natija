<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Services\Examinations\ExaminationRoster;
use App\Services\Examinations\ExaminationScheduling;
use App\Services\Examinations\ExaminationSymbols;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExaminationWorkflowController extends Controller
{
    public function symbols(Request $request, string $exam, string $class, ExaminationSymbols $service)
    {
        $this->guard();
        if ($request->input('action') === 'recover') {
            $data = $request->validate([
                'action' => ['required', 'in:recover'],
                'expected_revision' => ['required', 'integer', 'min:1'],
            ]);
        } else {
            $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'participant_id' => ['required', 'integer', 'min:1'], 'current_symbol_id' => ['prohibited'], 'mode' => ['required', Rule::in(['Manual', 'Automatic'])], 'symbol' => ['nullable', 'required_if:mode,Manual', 'prohibited_if:mode,Automatic', 'string', 'max:30'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted']]);
        }
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->allocate($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, (int) $class, $data);

        return redirect()->route('admin.examinations.workflow', [$exam, $class])->with('workflowSaved', isset($data['participant_id']) ? 'Symbol allocated.' : 'Missing symbols resolved.');
    }

    public function schedule(Request $request, string $exam, string $class, ExaminationScheduling $service)
    {
        $this->guard();
        $dateFields = [];
        if ($request->has('exam_date')) {
            $dateFields = $request->validate([
                'exam_date' => ['required', 'date_format:Y-m-d'],
                'end_date' => ['required', 'date_format:Y-m-d'],
                'start_time' => ['required', 'date_format:H:i,H:i:s'],
                'end_time' => ['required', 'date_format:H:i,H:i:s'],
            ]);
            $seconds = static fn (string $time) => strlen($time) === 5 ? $time.':00' : $time;
            $request->merge([
                'starts_at' => $dateFields['exam_date'].'T'.$seconds($dateFields['start_time']),
                'ends_at' => $dateFields['end_date'].'T'.$seconds($dateFields['end_time']),
            ]);
        }
        $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'schedule_revision' => ['required', 'integer', 'min:0'], 'exam_subject_id' => ['required', 'integer', 'min:1'], 'starts_at' => ['required', 'date_format:Y-m-d\TH:i:s'], 'ends_at' => ['required', 'date_format:Y-m-d\TH:i:s', 'after:starts_at'], 'location' => ['nullable', 'string', 'max:150'], 'reason' => ['sometimes', 'nullable', 'string', 'max:500'], 'confirmed' => ['sometimes', 'accepted']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data), ...array_keys($dateFields)]) !== [], 422);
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
        $participants = $class->participants()->orderBy('student_id')->orderBy('id')->paginate(25)->appends($filters);
        abort_if($participants->currentPage() > $participants->lastPage(), 404);
        $subjects = $class->examSubjects()->orderByRaw('starts_at IS NULL')->orderBy('starts_at')->orderBy('ends_at')->orderBy('code_snapshot')->orderBy('id')->paginate(25, ['*'], 'subjects_page')->appends($filters);
        abort_if($subjects->currentPage() > $subjects->lastPage(), 404);

        // Explain the same scheduling restrictions enforced by the save workflow.
        $missingSymbols = $class->roster_confirmed_at && $class->participants()
            ->where('roster_status', 'Included')->whereNull('symbol')->exists();
        $recoveryMessage = $missingSymbols ? app(ExaminationSymbols::class)->recoveryBlock($exam, $class) : null;
        $scheduleMessage = match (true) {
            $exam->status !== 'Draft' => 'Scheduling is read-only while the examination is '.$exam->status.'.',
            $class->hasOutput() || $class->marks()->where('status', '<>', 'Pending')->exists() => 'Scheduling is locked after marks or results are recorded.',
            ! $class->roster_confirmed_at && $participants->total() === 0 => 'Prepare participants before adding a subject schedule to check student conflicts.',
            default => null,
        };

        return view('admin.examination-workflow', compact('exam', 'class', 'participants', 'subjects', 'missingSymbols', 'recoveryMessage', 'scheduleMessage') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function roster(Request $request, string $exam, string $class, ExaminationRoster $service)
    {
        $this->guard();
        $data = $request->validate(['action' => ['required', Rule::in(['prepare', 'exclude', 'restore', 'finalize'])], 'expected_revision' => ['required', 'integer', 'min:1'], 'roster_revision' => ['required', 'integer', 'min:1'], 'reason' => [Rule::requiredIf(in_array($request->input('action'), ['exclude', 'restore'], true)), 'nullable', 'string', 'max:500'], 'confirmed' => $request->input('action') === 'prepare' ? ['sometimes', 'accepted'] : ['required', 'accepted'], 'participant_id' => ['required_if:action,exclude,restore', 'nullable', 'integer', 'min:1']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, (int) $class, $data);

        return redirect()->route('admin.examinations.workflow', [$exam, $class])->with('workflowSaved', 'Roster operation recorded.');
    }
}
