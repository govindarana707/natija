<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateExaminationRequest;
use App\Models\AcademicSession;
use App\Models\Examination;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Services\Examinations\ConfigureExamination;
use App\Services\Examinations\CreateExamination;
use App\Services\Examinations\ExaminationAvailability;
use App\Services\Examinations\ExaminationLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExaminationController extends Controller
{
    public function transition(Request $request, string $exam, ExaminationLifecycle $service): RedirectResponse
    {
        $this->guard();
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'target' => ['required', Rule::in(self::STATUSES)],
            'reason' => ['sometimes', 'string', 'max:500'],
            'confirmed' => ['sometimes', 'accepted'],
            'backup_confirmed' => $request->input('target') === 'Archived' ? ['required', 'accepted'] : ['prohibited'],
            'backup_reference' => ['required_if:target,Archived', 'nullable', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D'],
        ]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->transition($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, $data);

        return redirect()->route('admin.examinations.show', ['exam' => $exam, 'tab' => 'overview'])->with('examSaved', 'Examination transition recorded after readiness validation.');
    }

    public const STATUSES = ['Draft', 'Scheduled', 'In Progress', 'Marks Entry', 'Processing', 'Completed', 'Archived'];

    public function index(Request $request): View
    {
        $this->guard();
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'session_id' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'type_code' => ['nullable', 'string', Rule::in(config('examinations.types'))], 'status' => ['nullable', Rule::in(self::STATUSES)], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $context = Examination::query();
        if ($filters['session_id'] ?? null) {
            $context->where('session_id', $filters['session_id']);
        }
        if ($filters['class_id'] ?? null) {
            $context->whereHas('examClasses.schoolClass', fn ($q) => $q->whereKey($filters['class_id']));
        }

        $counts = (clone $context)->selectRaw(
            'COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS scheduled, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed',
            ['Scheduled', 'Completed']
        )->first();
        $overview = ['total' => (int) $counts->total, 'scheduled' => (int) $counts->scheduled, 'completed' => (int) $counts->completed];
        $total = $overview['total'];
        $query = (clone $context)->select(['id', 'code', 'name', 'session_id', 'type_code', 'starts_on', 'ends_on', 'status', 'result_system']);
        foreach (['type_code', 'status'] as $key) {
            if ($filters[$key] ?? null) {
                $query->where($key, $filters[$key]);
            }
        }
        if ($filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereRaw('LOCATE(?,name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,code)>0', [$filters['search']]));
        }

        $exams = $query->with(['session:id,label'])->withCount('examClasses')->orderByDesc('starts_on')->orderByDesc('id')->paginate(15)->appends($filters);
        abort_if($exams->currentPage() > $exams->lastPage(), 404);

        return view('admin.examinations', compact('exams', 'total', 'overview', 'filters') + $this->choices() + ['statuses' => self::STATUSES]);
    }

    public function store(CreateExaminationRequest $request, CreateExamination $service): RedirectResponse
    {
        $this->guard();
        $exam = $service->create($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());

        return redirect()->route('admin.examinations.show', $exam)->with('examSaved', 'Draft examination created.');
    }

    public function show(Request $request, string $exam): View
    {
        $this->guard();
        $exam = Examination::findOrFail($exam);
        Gate::authorize('view', $exam);
        $filters = $request->validate(['tab' => ['nullable', Rule::in(['overview', 'classes', 'subjects', 'marks', 'settings'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'exam_class_id' => ['nullable', 'integer', 'min:1'], 'edit_subject' => ['nullable', 'integer', 'min:1'], 'subjects_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $classes = $exam->examClasses()->with(['schoolClass:id,session_id,name,section_mode,status'])->withCount('examSubjects')->orderBy('id')->paginate(15)->appends($filters);
        abort_if($classes->currentPage() > $classes->lastPage(), 404);

        $selectedClass = isset($filters['exam_class_id']) ? $exam->examClasses()->whereKey($filters['exam_class_id'])->firstOrFail() : null;
        $subjects = null;
        $editingSubject = null;
        $subjectChoices = collect();
        if ($selectedClass) {
            $subjects = $selectedClass->examSubjects()->orderBy('code_snapshot')->orderBy('id')->paginate(15, ['*'], 'subjects_page')->appends($filters);
            abort_if($subjects->currentPage() > $subjects->lastPage(), 404);
            $subjectChoices = Subject::where('is_active', true)->whereDoesntHave('examSubjects', fn ($q) => $q->where('exam_class_id', $selectedClass->id))->orderBy('code')->limit(500)->get();
            $editingSubject = isset($filters['edit_subject']) ? $selectedClass->examSubjects()->whereKey($filters['edit_subject'])->firstOrFail() : null;
        } else {
            abort_if(isset($filters['edit_subject']), 404);
        }
        $editable = app(ConfigureExamination::class)->available($exam) && in_array($exam->session->status, ['Planned', 'Active'], true);

        $subjectReadiness = app(ExaminationAvailability::class)->rows($exam);

        $hasAvailabilityFilters = $request->hasAny(['availability_class', 'availability_subject', 'availability_status']);
        $activeTab = $filters['tab'] ?? ($hasAvailabilityFilters ? 'marks' : ($selectedClass ? 'subjects' : 'overview'));
        $lifecycle = $activeTab === 'overview' ? app(ExaminationLifecycle::class)->nextAction($exam) : null;
        $classOptions = $activeTab === 'subjects'
            ? $exam->examClasses()->with('schoolClass:id,name')->orderBy('id')->get(['id', 'exam_id', 'class_id'])
            : collect();

        return view('admin.examination-details', compact('exam', 'lifecycle', 'classes', 'selectedClass', 'subjects', 'editingSubject', 'subjectChoices', 'editable', 'subjectReadiness', 'activeTab', 'classOptions') + $this->choices());
    }

    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('viewAny', Examination::class);
    }

    private function choices(): array
    {
        return ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'], 'sessions' => AcademicSession::select(['id', 'label', 'status'])->orderByDesc('starts_on')->limit(100)->get(), 'types' => config('examinations.types'), 'offerings' => SchoolClass::select(['id', 'session_id', 'name', 'section_mode', 'status'])->with('session:id,label')->orderByDesc('session_id')->orderBy('display_order')->limit(500)->get()];
    }
}
