<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\RegisterTeacherRequest;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Teachers\RegisterTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function create(Request $request): View
    {
        Gate::authorize('create', Teacher::class);

        return $this->index($request)->with('registering', true);
    }

    public function store(RegisterTeacherRequest $request, RegisterTeacher $service): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $teacher = $service->register($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());

        return redirect()->route('admin.teachers.show', $teacher)->with('teacherRegistered', 'Teacher profile registered. No account, credentials or assignments were created.');
    }

    public function index(Request $request, ?string $teacher = null): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        Gate::authorize('read-academic-records', [Teacher::class]);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', Rule::in(['Active', 'OnLeave', 'Left', 'Retired'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'assignments_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $query = AcademicRecordReads::query(Teacher::class, $request->user());
        $total = (clone $query)->count();
        if ($filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereRaw('LOCATE(?,full_name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,teacher_code)>0', [$filters['search']])->orWhereRaw('LOCATE(?,phone)>0', [$filters['search']])->orWhereRaw('LOCATE(?,email)>0', [$filters['search']]));
        }
        if ($filters['status'] ?? null) {
            $query->where('employment_status', $filters['status']);
        }
        $teachers = $query->orderBy('full_name')->orderBy('id')->paginate(15)->appends($filters);
        abort_if($teachers->currentPage() > $teachers->lastPage(), 404);
        $detail = $teacher ? AcademicRecordReads::query(Teacher::class, $request->user())->findOrFail($teacher) : null;
        $account = null;
        $assignments = null;
        if ($detail) {
            Gate::authorize('viewAssignments', $detail);
            $assignments = $detail->teacherAssignments()->select(['id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'status', 'starts_at', 'ends_at'])->with(['classOffering:id,session_id,class_id', 'classOffering.session:id,label', 'classOffering.schoolClass:id,name', 'cohort:id,section_id', 'cohort.section:id,name', 'subjectOffering:id,subject_id', 'subjectOffering.subject:id,code,name'])->orderByDesc('starts_at')->orderByDesc('id')->paginate(15, ['*'], 'assignments_page')->appends($filters);
            abort_if($assignments->currentPage() > $assignments->lastPage(), 404);
            if (Gate::allows('viewAny', User::class)) {
                $account = User::whereHas('teacher', fn ($q) => $q->whereKey($detail->id))->select(['role', 'status'])->first()?->only(['role', 'status']);
            }
        }

        return view('admin.teachers', compact('teachers', 'detail', 'account', 'assignments', 'total', 'filters') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }
}
