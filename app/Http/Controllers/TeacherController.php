<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\RegisterTeacherRequest;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Teachers\ClassTeacherOptions;
use App\Services\Teachers\RegisterTeacher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function create(Request $request): View
    {
        Gate::authorize('create', Teacher::class);

        return $this->index($request)->with('registering', true);
    }

    public function store(RegisterTeacherRequest $request, RegisterTeacher $service): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        try {
            $credential = $service->register($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());
        } catch (ValidationException $error) {
            throw $error->errorBag('teacherRegistration');
        }

        return response()->view('staff.credentials', compact('credential'))->withHeaders([
            'Cache-Control' => 'no-store, private, max-age=0', 'Pragma' => 'no-cache', 'Expires' => '0', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function index(Request $request, ?string $teacher = null): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        Gate::authorize('read-academic-records', [Teacher::class]);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', Rule::in(['Active', 'OnLeave', 'Left', 'Retired'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'assignments_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $listFilters = array_diff_key($filters, ['assignments_page' => true]);
        $query = AcademicRecordReads::query(Teacher::class, $request->user());
        $total = (clone $query)->count();
        if ($filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereRaw('LOCATE(?,full_name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,teacher_code)>0', [$filters['search']])->orWhereRaw('LOCATE(?,phone)>0', [$filters['search']])->orWhereRaw('LOCATE(?,profile_email)>0', [$filters['search']]));
        }
        if ($filters['status'] ?? null) {
            $query->where('employment_status', $filters['status']);
        }
        $teachers = $query->orderBy('full_name')->orderBy('id')->paginate(15)->withPath(route('admin.teachers'))->appends($listFilters);
        abort_if($teachers->currentPage() > $teachers->lastPage(), 404);
        $detail = $teacher ? AcademicRecordReads::query(Teacher::class, $request->user())->where('teacher_code', $teacher)->firstOrFail() : null;
        $account = null;
        $assignments = null;
        $appointments = null;
        if ($detail) {
            Gate::authorize('viewAssignments', $detail);
            $assignments = $detail->teacherAssignments()->select(['id', 'class_id', 'section_label', 'subject_id', 'status', 'starts_at', 'ends_at'])->with(['schoolClass:id,session_id,name,section_mode,status', 'schoolClass.session:id,label', 'schoolClass:id,session_id,name,section_mode,status', 'subject:id,code,name,is_active', 'subject:id,code,name'])->orderByDesc('starts_at')->orderByDesc('id')->paginate(15, ['*'], 'assignments_page')->appends($filters);
            abort_if($assignments->currentPage() > $assignments->lastPage(), 404);
            if (Gate::allows('create', TeacherAssignment::class)) {
                $appointments = $this->classTeacherOptions($detail);
            }
            if (Gate::allows('viewAny', User::class)) {
                $account = User::whereKey($detail->id)->select(['role', 'status'])->first()?->only(['role', 'status']);
            }
        }

        $profile = compact('detail', 'account', 'assignments', 'appointments');
        if ($detail && $request->ajax()) {
            return view('admin.partials.teacher-details', $profile);
        }

        return view('admin.teachers', $profile + compact('teachers', 'total', 'filters', 'listFilters') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    private function classTeacherOptions(Teacher $detail): array
    {
        $classes = ClassTeacherOptions::offerings()->with([
            'session:id,label',
            'teacherAssignments' => fn ($rows) => $rows->whereNull('subject_id')->where('status', 'Active')
                ->select(['id', 'class_id', 'section_label', 'teacher_user_id', 'updated_at'])
                ->with('teacher:id,full_name,teacher_code')->chaperone()->orderBy('section_label'),
        ])->get();
        $current = $classes->flatMap->teacherAssignments->where('teacher_user_id', $detail->id);
        $replacements = $current->isEmpty() ? collect() : ClassTeacherOptions::teachers()->whereKeyNot($detail->id)
            ->where('status', 'Active')->get();
        $eligible = $detail->employment_status === 'Active' && Teacher::whereKey($detail->id)->where('status', 'Active')->exists();

        return compact('classes', 'current', 'replacements', 'eligible');
    }
}
