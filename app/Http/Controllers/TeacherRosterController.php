<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Services\Students\TeacherRoster;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeacherRosterController extends Controller
{
    private function guard(Request $request): array
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_unless(Teacher::where('user_id', $request->user()->id)->exists(), 403);

        return ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'];
    }

    public function index(Request $request, TeacherRoster $service): View
    {
        $preview = $this->guard($request);
        $filters = $request->validate(['session_id' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        abort_if(array_diff(array_keys($request->query()), array_keys($filters)) !== [], 422);
        $query = $service->assignments($request->user());
        $options = (clone $query)->orderBy('teacher_assignments.id')->limit(100)->get();
        if ($filters['session_id'] ?? null) {
            $query->whereHas('classOffering', fn ($q) => $q->where('session_id', $filters['session_id']));
        }
        if ($filters['class_id'] ?? null) {
            $query->whereHas('classOffering', fn ($q) => $q->where('class_id', $filters['class_id']));
        }
        $assignments = $query->orderBy('teacher_assignments.class_offering_id')->orderBy('teacher_assignments.cohort_id')->orderBy('teacher_assignments.subject_offering_id')->orderBy('teacher_assignments.id')->paginate(15)->appends($filters);
        abort_if($assignments->currentPage() > $assignments->lastPage(), 404);

        return view('teacher.classes', compact('assignments', 'options', 'filters', 'preview'));
    }

    public function roster(Request $request, TeacherRoster $service, string $assignment): View
    {
        $preview = $this->guard($request);
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        abort_if(array_diff(array_keys($request->query()), array_keys($filters)) !== [], 422);
        $record = $service->assignment($request->user(), (int) $assignment);
        $rows = $service->query($request->user(), $record)->orderByRaw('CAST(r.roll_number AS UNSIGNED)')->orderBy('s.student_code')->paginate(15);
        abort_if($rows->currentPage() > $rows->lastPage(), 404);

        return view('teacher.roster', compact('rows', 'preview'));
    }
}
