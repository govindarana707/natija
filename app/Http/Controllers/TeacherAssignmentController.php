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
use App\Services\Teachers\AssignmentDirectory;
use App\Services\Teachers\AssignmentLifecycle;
use App\Services\Teachers\ClassTeacherOptions;
use App\Services\Teachers\CreatePlannedAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

        if (! $profile && str_starts_with(url()->previous(), $destination.'?')) {
            // Return to the same filters. The last row on a page may have moved to history.
            parse_str(parse_url(url()->previous(), PHP_URL_QUERY), $parameters);
            $destination = route('admin.assignments', Arr::only($parameters, ['tab', 'session_id', 'class_id', 'teacher_user_id', 'subject_id', 'search', 'status']));
        }

        return redirect($destination)->with('assignmentSaved', $message);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', TeacherAssignment::class);

        return $this->index($request)->with([
            'creating' => true,
            'teachers' => ClassTeacherOptions::teachers()->get(),
            'subjects' => Subject::where('is_active', 1)->orderBy('code')->get(['id', 'code', 'name']),
            'offerings' => SchoolClass::where('status', 'Active')->with('session:id,label')->orderByDesc('session_id')->orderBy('display_order')->limit(500)->get(),
        ]);
    }

    public function store(CreateTeacherAssignmentRequest $request, CreatePlannedAssignment $service): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $data = $request->validated();
        if (isset($data['timezone'])) {
            foreach (['starts_at', 'ends_at'] as $field) {
                if (! empty($data[$field])) {
                    $data[$field] = CarbonImmutable::parse($data[$field], $data['timezone'])->utc()->format('Y-m-d\TH:i:s');
                }
            }
            unset($data['timezone']);
        }
        $service->create($request->user()->id, $request->session()->get('staff_auth_version'), $data);

        return redirect()->route('admin.assignments')->with('assignmentSaved', 'Planned assignment recorded. It grants no Teacher access until explicitly activated.');
    }

    public function index(Request $request): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('listAdministrative', TeacherAssignment::class);
        $filters = $request->validate([
            'tab' => ['sometimes', Rule::in(['subjects', 'classes', 'history'])],
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['Planned', 'Active', 'Ended', 'Cancelled', 'Assigned', 'Unassigned'])],
            'session_id' => ['nullable', 'integer', 'min:1'],
            'class_id' => ['nullable', 'integer', 'min:1'],
            'teacher_user_id' => ['nullable', 'integer', 'min:1'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $status = $filters['status'] ?? null;
        $tab = $filters['tab'] ?? match ($status) {
            'Ended', 'Cancelled' => 'history',
            'Assigned', 'Unassigned' => 'classes',
            default => 'subjects',
        };
        $statuses = match ($tab) {
            'classes' => ['Assigned', 'Unassigned'],
            'history' => ['Ended', 'Cancelled'],
            default => ['Active', 'Planned'],
        };
        if ($status && ! in_array($status, $statuses, true)) {
            unset($filters['status']);
        }
        $directory = new AssignmentDirectory;
        $listing = $tab === 'classes' ? $directory->responsibilities($filters) : $directory->records($filters, $tab);
        $assignments = $listing['assignments'];
        abort_if($assignments->currentPage() > $assignments->lastPage(), 404);
        $assignments->withPath(route('admin.assignments'))->appends($filters);
        $sessions = AcademicSession::select(['id', 'label', 'status'])->orderByDesc('starts_on')->orderByDesc('id')->get();
        $classes = SchoolClass::select(['id', 'name', 'session_id'])->with('session:id,label')
            ->orderByDesc('session_id')->orderBy('display_order')->orderBy('id')->get();
        $teachers = Teacher::select(['id', 'teacher_code', 'full_name', 'employment_status', 'status'])->orderBy('full_name')->orderBy('id')->get();
        $subjects = $tab === 'classes' ? collect() : Subject::orderBy('code')->get(['id', 'code', 'name', 'is_active']);

        return view('admin.assignments', $listing + compact('filters', 'sessions', 'classes', 'teachers', 'subjects', 'statuses', 'tab') + [
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => $sessions->firstWhere('status', 'Active')?->label ?? 'Not set'],
        ]);
    }
}
