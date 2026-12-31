<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\CorrectStudentRequest;
use App\Http\Requests\RegisterStudentRequest;
use App\Http\Requests\StudentEnrollmentRequest;
use App\Http\Requests\WithdrawEnrollmentRequest;
use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Services\Students\CorrectStudent;
use App\Services\Students\EnrollStudent;
use App\Services\Students\RegisterStudent;
use App\Services\Students\WithdrawEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function create(Request $request): View
    {
        Gate::authorize('create', Student::class);

        return $this->index($request)->with('registering', true);
    }

    public function store(RegisterStudentRequest $request, RegisterStudent $registrar): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $student = $registrar->register($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());

        return redirect()->route('admin.students.show', $student)->with('studentRegistered', 'Student registered. No enrollment or account was created.');
    }

    public function enroll(StudentEnrollmentRequest $request, EnrollStudent $service, string $student, ?string $enrollment = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $student, $request->validated(), $enrollment === null ? null : (int) $enrollment);

        return redirect()->route('admin.students.show', $student)->with('studentRegistered', 'Enrollment saved; roll reservation and history preserved.');
    }

    public function correctionForm(Request $request, string $student): View
    {
        Gate::authorize('access-admin-portal');
        $record = Student::findOrFail($student);
        Gate::authorize('correct', $record);

        return $this->index($request, $student)->with('correcting', $record);
    }

    public function correct(CorrectStudentRequest $request, CorrectStudent $service, string $student): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $student, $request->validated());

        return redirect()->route('admin.students.show', $student)->with('studentRegistered', 'Identity correction recorded. Permanent ID and history preserved.');
    }

    public function withdraw(WithdrawEnrollmentRequest $request, WithdrawEnrollment $service, string $student, string $enrollment): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $student, (int) $enrollment, $request->validated());

        return redirect()->route('admin.students.show', $student)->with('studentRegistered', 'Withdrawal recorded. Historical references and roll reservations preserved.');
    }

    public function index(Request $request, ?string $student = null): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        Gate::authorize('read-academic-records', [Student::class]);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', Rule::in(['Active', 'Archived'])], 'session_id' => ['nullable', 'integer', 'min:1', 'exists:academic_sessions,id'], 'class_id' => ['nullable', 'integer', 'min:1', 'exists:classes,id'], 'section_label' => ['nullable', 'string', 'max:40'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'history_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $sessions = AcademicRecordReads::query(AcademicSession::class, $request->user())
            ->orderByDesc('id')->limit(100)->get()->keyBy('id');
        $classes = AcademicRecordReads::query(SchoolClass::class, $request->user())
            ->orderByDesc('session_id')->orderBy('display_order')->orderBy('id')->limit(100)->get();
        $sectionless = $classes->firstWhere('id', $filters['class_id'] ?? null)?->section_mode === 'Sectionless';
        if ($sectionless) {
            unset($filters['section_label']);
        }

        $q = AcademicRecordReads::query(Student::class, $request->user());
        $total = (clone $q)->count();
        if (filled($filters['search'] ?? null)) {
            $q->where(fn ($q) => $q->whereRaw('LOCATE(?,full_name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,student_code)>0', [$filters['search']]));
        }
        if ($filters['status'] ?? null) {
            $q->where('status', $filters['status']);
        }
        if (($filters['session_id'] ?? null) || ($filters['class_id'] ?? null) || filled($filters['section_label'] ?? null)) {
            $q->whereHas('enrollments', function ($q) use ($filters) {
                if ($filters['session_id'] ?? null) {
                    $q->where('session_id', $filters['session_id']);
                }
                if ($filters['class_id'] ?? null) {
                    $q->where('class_id', $filters['class_id']);
                }
                if (filled($filters['section_label'] ?? null)) {
                    $q->where('section_label', $filters['section_label']);
                }
            });
        }
        $students = $q->orderBy('full_name')->orderBy('id')->paginate(15)->appends($filters);
        abort_if($students->currentPage() > $students->lastPage(), 404);
        $detail = $student ? AcademicRecordReads::query(Student::class, $request->user())->findOrFail($student) : null;
        $history = $detail ? AcademicRecordReads::query(Enrollment::class, $request->user())->where('student_id', $detail->id)->with(['session:id,label', 'schoolClass:id,session_id,name,section_mode,status'])->orderByDesc('starts_on')->orderByDesc('id')->paginate(15, ['*'], 'history_page')->appends($filters) : null;
        if ($history) {
            abort_if($history->currentPage() > $history->lastPage(), 404);
        }

        $details = [
            'detail' => $detail,
            'history' => $history,
            'listFilters' => array_diff_key($filters, ['history_page' => true]),
            'enrollmentScopes' => $detail ? AcademicRecordReads::query(SchoolClass::class, $request->user())
                ->where('status', 'Active')->with('session:id,label')->orderByDesc('session_id')
                ->orderBy('display_order')->limit(100)->get() : collect(),
        ];
        if ($detail && $request->routeIs('admin.students.show') && $request->ajax()) {
            return view('admin.partials.student-details', $details);
        }

        return view('admin.students', $details + [
            'students' => $students, 'total' => $total,
            'filters' => $filters, 'sessions' => $sessions, 'classes' => $classes, 'sectionless' => $sectionless,
            'preview' => [
                'school' => SchoolProfile::find(1)?->name ?? 'NATIJA',
                'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set',
            ],
        ]);
    }
}
