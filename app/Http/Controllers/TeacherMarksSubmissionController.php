<?php

namespace App\Http\Controllers;

use App\Authorization\MarksAccess;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TeacherMarksSubmissionController extends Controller
{
    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-teacher-portal');
    }

    private function preview(): array
    {
        return ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'];
    }

    public function index(Request $request)
    {
        $this->guard();
        $filters = $request->validate(['exam_id' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'exam_subject_id' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::in(['Submitted', 'Verified', 'Returned'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $query = MarksAccess::visible($request->user())->whereNotNull('marks.submitted_at');
        if ($filters['exam_id'] ?? null) {
            $query->whereHas('examClass', fn ($q) => $q->where('exam_id', $filters['exam_id']));
        }
        foreach (['class_id', 'exam_subject_id', 'status'] as $key) {
            if ($filters[$key] ?? null) {
                $query->where('marks.'.$key, $filters[$key]);
            }
        }
        $marks = $query->with(['examClass.examination:id,name,code', 'examClass.schoolClass:id,name', 'examSubject:id,code_snapshot,name_snapshot', 'participant:id,roll_snapshot'])
            ->orderByDesc('marks.submitted_at')->orderByDesc('marks.id')->paginate(15)->appends($filters);
        abort_if($marks->currentPage() > $marks->lastPage(), 404);
        $choices = MarksAccess::subjects($request->user())->with(['examClass.examination:id,name,code', 'examClass.schoolClass:id,name'])->orderBy('id')->limit(500)->get();

        return view('teacher.submitted-marks', compact('marks', 'filters', 'choices') + ['preview' => $this->preview()]);
    }

    public function show(Request $request, string $submission)
    {
        $this->guard();
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $mark = MarksAccess::visible($request->user())->whereNotNull('marks.submitted_at')->whereKey($submission)->first();
        abort_unless($mark, 403);
        $students = MarksAccess::roster($request->user(), $mark->examSubject, $mark->section_label)->where('ps.id', $mark->id)->paginate(1);
        abort_if($students->currentPage() > 1 || $students->isEmpty(), 404);

        return view('teacher.submission-details', compact('mark', 'students') + ['preview' => $this->preview()]);
    }
}
