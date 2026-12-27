<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\ExamSubject;
use App\Models\SchoolProfile;
use App\Models\TeacherAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TeacherExaminationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-teacher-portal');
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'session_id' => ['nullable', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $query = TeacherAssignment::currentFor($request->user())
            ->join('exam_subjects as es', fn ($join) => $join->on('es.subject_offering_id', '=', 'teacher_assignments.subject_offering_id')->on('es.class_offering_id', '=', 'teacher_assignments.class_offering_id'))
            ->join('exam_classes as ec', 'ec.id', '=', 'es.exam_class_id')->join('examinations as e', 'e.id', '=', 'ec.exam_id')
            ->join('academic_sessions as a', 'a.id', '=', 'ec.session_id')->join('class_offerings as co', 'co.id', '=', 'ec.class_offering_id')->join('classes as c', 'c.id', '=', 'co.class_id')
            ->join('cohorts as ch', 'ch.id', '=', 'teacher_assignments.cohort_id')->leftJoin('sections as s', 's.id', '=', 'ch.section_id')
            ->leftJoin('exam_schedules as slot', 'slot.exam_subject_id', '=', 'es.id')
            ->select(['teacher_assignments.id as assignment_id', 'es.id as exam_subject_id', 'e.name as exam_name', 'e.code', 'e.status as exam_status', 'e.starts_on', 'a.label as session_label', 'c.name as class_name', 's.name as section_name', 'es.code_snapshot', 'es.name_snapshot', 'es.theory_max', 'es.practical_max', 'slot.starts_at as slot_start', 'slot.ends_at as slot_end', 'slot.location']);
        if ($filters['session_id'] ?? null) {
            $query->where('ec.session_id', $filters['session_id']);
        }
        if ($filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereRaw('LOCATE(?,e.name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,e.code)>0', [$filters['search']]));
        }
        $rows = $query->orderByDesc('e.starts_on')->orderBy('es.id')->orderBy('teacher_assignments.id')->paginate(20)->appends($filters);
        abort_if($rows->currentPage() > $rows->lastPage(), 404);

        return view('teacher.examinations', compact('rows', 'filters') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function roster(Request $request, string $assignment, string $subject)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-teacher-portal');
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $scope = TeacherAssignment::currentFor($request->user())->whereKey($assignment)->first();
        abort_unless($scope, 403);
        $subject = ExamSubject::whereKey($subject)->where('class_offering_id', $scope->class_offering_id)->where('subject_offering_id', $scope->subject_offering_id)->first();
        abort_unless($subject, 403);
        Gate::authorize('viewAssigned', $subject);
        abort_unless($scope->class_offering_id === $subject->class_offering_id && $scope->subject_offering_id === $subject->subject_offering_id, 403);
        abort_unless($subject->examClass->roster_confirmed_at !== null, 409, 'Examination roster is not finalized.');
        $students = DB::table('participant_subjects as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->leftJoin('participant_symbols as sym', fn ($j) => $j->on('sym.participant_id', '=', 'p.id')->where('sym.is_current', 1))
            ->whereExists(TeacherAssignment::currentFor($request->user())->whereKey($scope->id)->where('class_offering_id', $scope->class_offering_id)->where('cohort_id', $scope->cohort_id)->where('subject_offering_id', $scope->subject_offering_id)->selectRaw('1')->toBase())
            ->where('ps.exam_subject_id', $subject->id)->where('ps.cohort_id', $scope->cohort_id)->where('ps.is_applicable', 1)->where('p.roster_status', 'Included')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.student_code')) AS student_code, JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.full_name')) AS full_name")
            ->addSelect(['p.roll_snapshot', 'sym.symbol'])->orderBy('p.roll_snapshot')->orderBy('p.student_id')->paginate(25);
        abort_if($students->currentPage() > $students->lastPage(), 404);

        return view('teacher.examination-roster', compact('students', 'subject', 'scope') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => $subject->examClass->session->label]]);
    }
}
