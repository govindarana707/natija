<?php

namespace App\Authorization;

use App\Models\AcademicSession;
use App\Models\Cohort;
use App\Models\ExamSubject;
use App\Models\MarksBatch;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MarksAccess
{
    public static function batches(User $actor): Builder
    {
        $query = MarksBatch::query()->join('exam_subjects as bs', 'bs.id', '=', 'marks_batches.exam_subject_id')->select('marks_batches.*')
            ->whereExists(self::subjects($actor)->whereColumn('exam_subjects.id', 'marks_batches.exam_subject_id')->selectRaw('1')->toBase());
        if ($actor->role !== 'Admin') {
            $query->whereExists(TeacherAssignment::currentFor($actor)->whereColumn('teacher_assignments.class_offering_id', 'marks_batches.class_offering_id')->whereColumn('teacher_assignments.cohort_id', 'marks_batches.cohort_id')->whereColumn('teacher_assignments.subject_offering_id', 'bs.subject_offering_id')->selectRaw('1')->toBase());
        }

        return $query;
    }

    public static function subjects(User $actor): Builder
    {
        $query = ExamSubject::query();
        if ($actor->role === 'Admin') {
            return $query->whereHas('examClass', fn ($q) => $q->whereIn('session_id', AcademicRecordReads::query(AcademicSession::class, $actor)->select('academic_sessions.id')));
        }

        return $query->whereExists(TeacherAssignment::currentFor($actor)->whereColumn('teacher_assignments.class_offering_id', 'exam_subjects.class_offering_id')->whereColumn('teacher_assignments.subject_offering_id', 'exam_subjects.subject_offering_id')->selectRaw('1')->toBase());
    }

    public static function cohorts(User $actor, ExamSubject $subject): Builder
    {
        $query = Cohort::where('class_offering_id', $subject->class_offering_id)->whereExists(self::subjects($actor)->whereKey($subject->id)->selectRaw('1')->toBase());
        if ($actor->role !== 'Admin') {
            $query->whereIn('id', TeacherAssignment::currentFor($actor)->where('class_offering_id', $subject->class_offering_id)->where('subject_offering_id', $subject->subject_offering_id)->select('teacher_assignments.cohort_id'));
        }

        return $query;
    }

    public static function allowed(User $actor, ExamSubject $subject, Cohort $cohort): bool
    {
        return $subject->exists && $cohort->exists && self::cohorts($actor, $subject)->whereKey($cohort->id)->exists();
    }

    public static function roster(User $actor, ExamSubject $subject, Cohort $cohort): \Illuminate\Database\Query\Builder
    {
        return DB::table('participant_subjects as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->join('exam_classes as ec', 'ec.id', '=', 'ps.exam_class_id')
            ->leftJoin('marks_entries as me', 'me.participant_subject_id', '=', 'ps.id')->where('ps.exam_subject_id', $subject->id)->where('ps.cohort_id', $cohort->id)->where('ps.is_applicable', 1)->where('p.roster_status', 'Included')->whereNotNull('ec.roster_confirmed_at')
            ->whereExists(self::cohorts($actor, $subject)->whereKey($cohort->id)->selectRaw('1')->toBase())
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.student_code')) AS student_code, JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.full_name')) AS full_name")
            ->addSelect(['ps.id as participant_subject_id', 'p.roll_snapshot', 'me.id as entry_id', 'me.revision as entry_revision', 'me.theory_mark', 'me.practical_mark', 'me.theory_absent', 'me.practical_absent']);
    }
}
