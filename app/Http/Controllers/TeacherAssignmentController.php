<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateTeacherAssignmentRequest;
use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\SchoolProfile;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\Teachers\AssignmentLifecycle;
use App\Services\Teachers\CreatePlannedAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherAssignmentController extends Controller
{
    public function lifecycle(Request $request, string $assignment, AssignmentLifecycle $service): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('create', TeacherAssignment::class);
        $data = $request->validate(['action' => ['required', Rule::in(['activate', 'cancel', 'end', 'reassign'])], 'expected_updated_at' => ['required', 'date_format:Y-m-d H:i:s.u'], 'reason' => ['required', 'string', 'max:500', 'not_regex:/[\x00-\x1F\x7F]/u'], 'confirmed' => ['required', 'accepted'], 'replacement_teacher_user_id' => ['nullable', 'required_if:action,reassign', 'prohibited_unless:action,reassign', 'integer', 'min:1']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->change($request->user()->id, $request->session()->get('staff_auth_version'), (int) $assignment, $data);

        return redirect()->route('admin.assignments')->with('assignmentSaved', 'Assignment lifecycle operation recorded.');
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', TeacherAssignment::class);

        return $this->index($request)->with([
            'creating' => true,
            'teachers' => Teacher::select(['id', 'teacher_code', 'full_name'])->where('employment_status', 'Active')->orderBy('full_name')->orderBy('id')->limit(500)->get(),
            'offerings' => ClassOffering::select(['id', 'session_id', 'class_id'])->where('status', 'Active')->whereHas('session', fn ($q) => $q->whereIn('status', ['Planned', 'Active']))->with(['session:id,label', 'schoolClass:id,name'])->orderBy('id')->limit(500)->get(),
            'cohorts' => Cohort::select(['id', 'class_offering_id', 'section_id'])->where('status', 'Active')->with('section:id,name')->orderBy('id')->limit(500)->get(),
            'subjects' => SubjectOffering::select(['id', 'class_offering_id', 'subject_id'])->where('is_active', true)->with('subject:id,code,name')->orderBy('id')->limit(500)->get(),
        ]);
    }

    public function store(CreateTeacherAssignmentRequest $request, CreatePlannedAssignment $service): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->create($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());

        return redirect()->route('admin.assignments')->with('assignmentSaved', 'Planned assignment recorded. It grants no Teacher access until explicitly activated.');
    }

    public function index(Request $request): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('listAdministrative', TeacherAssignment::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['Planned', 'Active', 'Ended', 'Cancelled'])],
            'session_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $query = TeacherAssignment::select(['id', 'teacher_user_id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'status', 'starts_at', 'ends_at', 'updated_at'])
            ->with(['teacher:id,teacher_code,full_name', 'classOffering:id,session_id,class_id', 'classOffering.session:id,label', 'classOffering.schoolClass:id,name', 'cohort:id,section_id', 'cohort.section:id,name', 'subjectOffering:id,subject_id', 'subjectOffering.subject:id,code,name']);
        $total = (clone $query)->count();
        if ($filters['session_id'] ?? null) {
            $query->whereHas('classOffering', fn ($q) => $q->where('session_id', $filters['session_id']));
        }
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        if ($filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereHas('teacher', fn ($t) => $t->whereRaw('LOCATE(?,full_name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,teacher_code)>0', [$filters['search']]))
                ->orWhereHas('subjectOffering.subject', fn ($s) => $s->whereRaw('LOCATE(?,code)>0', [$filters['search']])->orWhereRaw('LOCATE(?,name)>0', [$filters['search']])));
        }
        $assignments = $query->orderByDesc('starts_at')->orderByDesc('id')->paginate(15)->appends($filters);
        abort_if($assignments->currentPage() > $assignments->lastPage(), 404);

        return view('admin.assignments', compact('assignments', 'total', 'filters') + [
            'eligibleTeachers' => Teacher::select(['id', 'teacher_code', 'full_name'])->where('employment_status', 'Active')->orderBy('full_name')->orderBy('id')->limit(500)->get(),
            'sessions' => AcademicSession::select(['id', 'label'])->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get(),
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'],
        ]);
    }
}
