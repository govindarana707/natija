<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateExaminationRequest;
use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Examination;
use App\Models\ExamType;
use App\Models\GradingPolicy;
use App\Models\SchoolProfile;
use App\Services\Examinations\ConfigureExamination;
use App\Services\Examinations\CreateExamination;
use App\Services\Examinations\ExaminationLifecycle;
use App\Services\Examinations\ProvisionInitialGradingPolicy;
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
        $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'target' => ['required', Rule::in(self::STATUSES)], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'backup_confirmed' => $request->input('target') === 'Archived' ? ['required', 'accepted'] : ['prohibited'], 'backup_reference' => ['required_if:target,Archived', 'nullable', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->transition($request->user()->id, $request->session()->get('staff_auth_version'), (int) $exam, $data);

        return redirect()->route('admin.examinations.show', $exam)->with('examSaved', 'Examination transition recorded after readiness validation.');
    }

    public function provisionGradingPolicy(Request $request, ProvisionInitialGradingPolicy $service): RedirectResponse
    {
        $this->guard();
        Gate::authorize('provisionGradingPolicy', Examination::class);
        $data = $request->validate(['confirmed' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:500']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->provision($request->user()->id, $request->session()->get('staff_auth_version'), $data['reason']);

        return redirect()->route('admin.examinations')->with('examSaved', 'Approved initial grading policy is available. Existing policies and examinations were preserved.');
    }

    public const STATUSES = ['Draft', 'Scheduled', 'In Progress', 'Marks Entry', 'Processing', 'Completed', 'Archived'];

    public function index(Request $request): View
    {
        $this->guard();
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'session_id' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'exam_type_id' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::in(self::STATUSES)], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $query = Examination::select(['id', 'code', 'name', 'session_id', 'exam_type_id', 'starts_on', 'ends_on', 'status']);
        $total = (clone $query)->count();
        foreach (['session_id', 'exam_type_id', 'status'] as $key) {
            if ($filters[$key] ?? null) {
                $query->where($key, $filters[$key]);
            }
        }
        if ($filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereRaw('LOCATE(?,name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,code)>0', [$filters['search']]));
        }
        if ($filters['class_id'] ?? null) {
            $query->whereHas('examClasses.classOffering', fn ($q) => $q->where('class_id', $filters['class_id']));
        }
        $exams = $query->with(['session:id,label', 'examType:id,name'])->withCount('examClasses')->orderByDesc('starts_on')->orderByDesc('id')->paginate(15)->appends($filters);
        abort_if($exams->currentPage() > $exams->lastPage(), 404);

        return view('admin.examinations', compact('exams', 'total', 'filters') + $this->choices() + ['statuses' => self::STATUSES]);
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
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'exam_class_id' => ['nullable', 'integer', 'min:1'], 'edit_subject' => ['nullable', 'integer', 'min:1'], 'subjects_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $classes = $exam->examClasses()->with(['classOffering.schoolClass:id,name', 'gradingPolicy:id,name,version'])->withCount('examSubjects')->orderBy('id')->paginate(15)->appends($filters);
        abort_if($classes->currentPage() > $classes->lastPage(), 404);

        $selectedClass = isset($filters['exam_class_id']) ? $exam->examClasses()->whereKey($filters['exam_class_id'])->firstOrFail() : null;
        $subjects = null;
        $editingSubject = null;
        $subjectChoices = collect();
        if ($selectedClass) {
            $subjects = $selectedClass->examSubjects()->orderBy('code_snapshot')->orderBy('id')->paginate(15, ['*'], 'subjects_page')->appends($filters);
            abort_if($subjects->currentPage() > $subjects->lastPage(), 404);
            $subjectChoices = $selectedClass->classOffering->subjectOfferings()->select(['id', 'subject_id', 'requirement_kind'])->where('is_active', true)->whereHas('subject', fn ($q) => $q->where('is_active', true))->whereDoesntHave('examSubjects', fn ($q) => $q->where('exam_class_id', $selectedClass->id))->with('subject:id,code,name')->orderBy('subject_id')->limit(500)->get();
            $editingSubject = isset($filters['edit_subject']) ? $selectedClass->examSubjects()->whereKey($filters['edit_subject'])->firstOrFail() : null;
        } else {
            abort_if(isset($filters['edit_subject']), 404);
        }
        $editable = app(ConfigureExamination::class)->available($exam) && in_array($exam->session->status, ['Planned', 'Active'], true);

        return view('admin.examination-details', compact('exam', 'classes', 'selectedClass', 'subjects', 'editingSubject', 'subjectChoices', 'editable') + $this->choices());
    }

    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('viewAny', Examination::class);
    }

    private function choices(): array
    {
        return ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'], 'sessions' => AcademicSession::select(['id', 'label', 'status'])->orderByDesc('starts_on')->limit(100)->get(), 'types' => ExamType::select(['id', 'name', 'is_active'])->orderBy('name')->limit(100)->get(), 'offerings' => ClassOffering::select(['id', 'session_id', 'class_id', 'status'])->with(['schoolClass:id,name', 'session:id,label'])->orderByDesc('session_id')->orderBy('class_id')->limit(500)->get(), 'policies' => GradingPolicy::select(['id', 'name', 'version'])->where('status', 'Active')->whereNotNull('approved_by')->whereNotNull('approved_at')->orderBy('name')->limit(100)->get()];
    }
}
