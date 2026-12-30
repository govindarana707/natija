<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\Examination;
use App\Models\ResultRun;
use App\Models\SchoolProfile;
use App\Services\Results\PublicationService;
use App\Services\Results\ResultProcessingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ResultController extends Controller
{
    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('viewAny', ResultRun::class);
    }

    private function payload(Request $request, bool $verification = false): array
    {
        $rules = [];
        foreach (['exam_id', 'exam_class_id', 'expected_exam_revision', 'source_revision', 'configuration_revision', 'roster_revision'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1'];
        }
        $rules['confirmed'] = ['required', 'accepted'];
        if ($verification) {
            $rules['reason'] = ['required', 'string', 'max:1000'];
        } else {
            $rules['request_key'] = ['required', 'uuid'];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($rules)]) !== [], 422);

        return $data;
    }

    public function publication(Request $request, PublicationService $service)
    {
        $this->guard();
        $rules = [];
        foreach (['exam_id', 'exam_class_id', 'expected_exam_revision', 'source_revision', 'configuration_revision', 'roster_revision', 'grant_epoch', 'run_id'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1'];
        }
        $rules += ['withdrawal_category' => ['nullable', Rule::in(['incorrect', 'unauthorized', 'privacy'])], 'current_publication_id' => ['required', 'integer', 'min:0'], 'action' => ['required', Rule::in(['publish', 'withdraw'])], 'confirmed' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:1000'], 'backup_confirmed' => $request->input('action') === 'publish' ? ['required', 'accepted'] : ['sometimes', 'accepted'], 'backup_reference' => ['required_if:action,publish', 'nullable', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($rules)]) !== [], 422);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $data['exam_id'], (int) $data['exam_class_id'], $data);

        return redirect()->route('admin.results', ['exam_id' => $data['exam_id'], 'exam_class_id' => $data['exam_class_id'], 'run_id' => $data['run_id']])->with('resultsSaved', 'Publication authority updated atomically.');
    }

    public function process(Request $request, ResultProcessingService $service)
    {
        $this->guard();
        Gate::authorize('process', ResultRun::class);
        $data = $this->payload($request);
        $run = $service->process($request->user()->id, $request->session()->get('staff_auth_version'), (int) $data['exam_id'], (int) $data['exam_class_id'], $data);

        return redirect()->route('admin.results', ['exam_id' => $data['exam_id'], 'exam_class_id' => $data['exam_class_id'], 'run_id' => $run->id])->with('resultsSaved', 'Complete class result revision available. No publication occurred.');
    }

    public function verify(Request $request, string $run, ResultProcessingService $service)
    {
        $this->guard();
        $data = $this->payload($request, true);
        $service->verify($request->user()->id, $request->session()->get('staff_auth_version'), (int) $data['exam_id'], (int) $data['exam_class_id'], (int) $run, $data);

        return redirect()->route('admin.results', ['exam_id' => $data['exam_id'], 'exam_class_id' => $data['exam_class_id'], 'run_id' => $run])->with('resultsSaved', 'Processed result separately verified against the current exact source. Publication remains unavailable.');
    }

    public function index(Request $request)
    {
        $this->guard();
        $filters = $request->validate(['exam_id' => ['nullable', 'integer', 'min:1'], 'exam_class_id' => ['nullable', 'integer', 'min:1'], 'run_id' => ['nullable', 'integer', 'min:1'], 'section_label' => ['nullable', 'string', 'max:40'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'merit_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $exams = Examination::orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get(['id', 'name', 'code']);
        $exam = null;
        $class = null;
        $run = null;
        $records = null;
        $merit = null;
        $scope = null;
        $runs = collect();
        $sectionLabels = collect();
        $classes = collect();
        if ($filters['exam_id'] ?? null) {
            $exam = Examination::findOrFail($filters['exam_id']);
            $classes = $exam->examClasses()->with('schoolClass:id,session_id,name,section_mode,status')->orderBy('id')->limit(100)->get();
        }
        if ($filters['exam_class_id'] ?? null) {
            abort_unless($exam, 422, 'Select an examination.');
            $class = $exam->examClasses()->whereKey($filters['exam_class_id'])->firstOrFail();
            $sectionLabels = $class->participants()->select('section_label')->distinct()->orderBy('section_label')->pluck('section_label');
            if ($filters['section_label'] ?? null) {
                abort_unless($sectionLabels->contains($filters['section_label']), 404);
            }
            $runs = $class->resultRuns()->where('status', '<>', 'Invalidated')->orderByDesc('run_no')->limit(100)->get();
            $run = isset($filters['run_id']) ? $class->resultRuns()->where('status', '<>', 'Invalidated')->whereKey($filters['run_id'])->firstOrFail() : $runs->first();
            $scope = ['exam_id' => $exam->id, 'exam_class_id' => $class->id, 'expected_exam_revision' => $exam->revision, 'source_revision' => $class->source_revision, 'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision];
            if ($run) {
                Gate::authorize('view', $run);
                $query = $run->studentResults()->when($filters['section_label'] ?? null, fn ($q, $id) => $q->whereHas('participant', fn ($p) => $p->where('section_label', $id)));
                $records = (clone $query)->with(['subjectResults.mark'])->orderBy('participant_id')->paginate(25)->appends($filters);
                $merit = (clone $query)->where('result_status', 'Pass')->orderBy('rank_number')->orderByRaw("JSON_UNQUOTE(JSON_EXTRACT(identity_snapshot,'$.student_code'))")->paginate(25, ['*'], 'merit_page')->appends($filters);
                abort_if($records->currentPage() > $records->lastPage() || $merit->currentPage() > $merit->lastPage(), 404);
            }
        }

        return view('admin.results', compact('exams', 'exam', 'classes', 'class', 'sectionLabels', 'run', 'runs', 'scope', 'records', 'merit', 'filters') + ['requestKey' => Str::uuid()->toString(), 'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }
}
