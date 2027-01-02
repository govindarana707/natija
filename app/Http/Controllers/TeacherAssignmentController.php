<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateTeacherAssignmentRequest;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\Teachers\AssignClassTeacher;
use App\Services\Teachers\AssignmentLifecycle;
use App\Services\Teachers\ClassTeacherOptions;
use App\Services\Teachers\CreatePlannedAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherAssignmentController extends Controller
{
    public function assignClass(Request $request, AssignClassTeacher $service): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('create', TeacherAssignment::class);
        $data = $request->validate([
            'from_teacher' => ['sometimes', 'string', 'regex:/^TCH[0-9]{4}$/D'],
            'session_id' => ['required', 'integer', 'min:1'],
            'class_id' => ['required', 'integer', 'min:1'],
            'section_label' => ['nullable', 'string', 'max:40'],
            'teacher_user_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'confirmed' => ['required', 'accepted'],
        ]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $profile = $data['from_teacher'] ?? null;
        unset($data['from_teacher']);
        $service->assign($request->user()->id, $request->session()->get('staff_auth_version'), $data);

        return $this->assignmentSaved($profile, 'Class teacher assigned.');
    }

    public function lifecycle(Request $request, string $assignment, AssignmentLifecycle $service): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('create', TeacherAssignment::class);
        $data = $request->validate([
            'from_teacher' => ['sometimes', 'string', 'regex:/^TCH[0-9]{4}$/D'],
            'action' => ['required', Rule::in(['activate', 'cancel', 'end', 'reassign'])],
            'expected_updated_at' => ['required', 'date_format:Y-m-d H:i:s.u'],
            'reason' => ['required', 'string', 'max:500', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'confirmed' => ['required', 'accepted'],
            'replacement_teacher_user_id' => ['nullable', 'required_if:action,reassign', 'prohibited_unless:action,reassign', 'integer', 'min:1'],
        ]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $profile = $data['from_teacher'] ?? null;
        unset($data['from_teacher']);
        $service->change($request->user()->id, $request->session()->get('staff_auth_version'), (int) $assignment, $data);

        return $this->assignmentSaved($profile, 'Assignment lifecycle operation recorded.');
    }

    private function assignmentSaved(?string $profile, string $message): RedirectResponse
    {
        $destination = $profile ? route('admin.teachers.show', $profile).'#teacher-details' : route('admin.assignments');

        return redirect($destination)->with('assignmentSaved', $message);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', TeacherAssignment::class);

        return $this->index($request)->with([
            'creating' => true,
            'teachers' => Teacher::select(['id', 'teacher_code', 'full_name'])->where('employment_status', 'Active')->orderBy('full_name')->orderBy('id')->limit(500)->get(),
            'offerings' => SchoolClass::where('status', 'Active')->with('session:id,label')->orderByDesc('session_id')->orderBy('display_order')->limit(500)->get(),
            'subjects' => Subject::where('is_active', 1)->orderBy('code')->limit(500)->get(['id', 'code', 'name']),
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
            'class_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $query = TeacherAssignment::select(['id', 'teacher_user_id', 'class_id', 'section_label', 'subject_id', 'status', 'starts_at', 'ends_at', 'updated_at'])
            ->with(['teacher:id,teacher_code,full_name', 'schoolClass:id,session_id,name,section_mode,status', 'schoolClass.session:id,label', 'schoolClass:id,session_id,name,section_mode,status', 'subject:id,code,name,is_active', 'subject:id,code,name']);
        $total = (clone $query)->count();
        if ($filters['session_id'] ?? null) {
            $query->whereHas('schoolClass', fn ($q) => $q->where('session_id', $filters['session_id']));
        }
        if ($filters['class_id'] ?? null) {
            $query->where('class_id', $filters['class_id']);
        }
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        if ($filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereHas('teacher', fn ($t) => $t->whereRaw('LOCATE(?,full_name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,teacher_code)>0', [$filters['search']]))
                ->orWhereHas('subject', fn ($s) => $s->whereRaw('LOCATE(?,code)>0', [$filters['search']])->orWhereRaw('LOCATE(?,name)>0', [$filters['search']])));
        }
        $assignments = $query->orderByDesc('starts_at')->orderByDesc('id')->paginate(15)->appends($filters);
        abort_if($assignments->currentPage() > $assignments->lastPage(), 404);

        return view('admin.assignments', compact('assignments', 'total', 'filters') + [
            'classOptions' => ClassTeacherOptions::offerings()->get(),
            'eligibleTeachers' => ClassTeacherOptions::teachers()->get(),
            'sessions' => AcademicSession::select(['id', 'label'])->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get(),
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'],
        ]);
    }
}
