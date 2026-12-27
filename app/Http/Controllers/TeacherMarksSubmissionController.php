<?php

namespace App\Http\Controllers;

use App\Authorization\MarksAccess;
use App\Models\AcademicSession;
use App\Models\MarksSubmission;
use App\Models\SchoolProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $filters = $request->validate(['exam_id' => ['nullable', 'integer', 'min:1'], 'class_offering_id' => ['nullable', 'integer', 'min:1'], 'exam_subject_id' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::in(['Submitted', 'Verified', 'Returned'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $query = MarksAccess::batches($request->user())->whereHas('currentSubmission');
        if ($filters['exam_id'] ?? null) {
            $query->whereHas('examClass', fn ($q) => $q->where('exam_id', $filters['exam_id']));
        }
        foreach (['class_offering_id', 'exam_subject_id'] as $key) {
            if ($filters[$key] ?? null) {
                $query->where('marks_batches.'.$key, $filters[$key]);
            }
        }
        if ($filters['status'] ?? null) {
            $query->whereHas('currentSubmission', fn ($q) => $q->where('status', $filters['status']));
        }
        $batches = $query->with(['examClass.examination:id,name,code', 'classOffering.schoolClass:id,name', 'cohort.section:id,name', 'examSubject:id,code_snapshot,name_snapshot', 'currentSubmission' => fn ($q) => $q->select(['id', 'batch_id', 'status', 'submitted_at', 'submission_no', 'review_reason'])->withCount('marks')])->orderByDesc('marks_batches.id')->paginate(15)->appends($filters);
        abort_if($batches->currentPage() > $batches->lastPage(), 404);
        $choices = MarksAccess::subjects($request->user())->with(['examClass.examination:id,name,code', 'examClass.classOffering.schoolClass:id,name'])->orderBy('id')->limit(500)->get();

        return view('teacher.submitted-marks', compact('batches', 'filters', 'choices') + ['preview' => $this->preview()]);
    }

    public function show(Request $request, string $submission)
    {
        $this->guard();
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $submission = MarksSubmission::whereIn('batch_id', MarksAccess::batches($request->user())->select('marks_batches.id'))->whereKey($submission)->first();
        abort_unless($submission, 403);
        $students = DB::table('submitted_marks as sm')->join('participant_subjects as ps', 'ps.id', '=', 'sm.participant_subject_id')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->where('sm.submission_id', $submission->id)
            ->whereExists(MarksAccess::batches($request->user())->whereKey($submission->batch_id)->selectRaw('1')->toBase())
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.student_code')) AS student_code, JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.full_name')) AS full_name")
            ->addSelect(['p.roll_snapshot', 'sm.theory_mark', 'sm.practical_mark', 'sm.theory_absent', 'sm.practical_absent'])->orderByRaw('p.roll_snapshot IS NULL')->orderByRaw('CAST(p.roll_snapshot AS UNSIGNED)')->orderBy('p.student_id')->paginate(25);
        abort_if($students->currentPage() > $students->lastPage(), 404);

        return view('teacher.submission-details', compact('submission', 'students') + ['preview' => $this->preview()]);
    }
}
