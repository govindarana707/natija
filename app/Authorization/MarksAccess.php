<?php

namespace App\Authorization;

use App\Models\AcademicSession;
use App\Models\ExamSubject;
use App\Models\Mark;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Support\SectionLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

class MarksAccess
{
    public static function visible(User $actor): Builder
    {
        $query = Mark::query()->join('exam_subjects as bs', 'bs.id', '=', 'marks.exam_subject_id')->select('marks.*')->whereExists(self::subjects($actor)->whereColumn('exam_subjects.id', 'marks.exam_subject_id')->selectRaw('1')->toBase());
        if ($actor->role !== 'Admin') {
            $query->whereExists(TeacherAssignment::currentFor($actor)->whereColumn('teacher_assignments.class_id', 'marks.class_id')->whereColumn('teacher_assignments.section_label', 'marks.section_label')->whereColumn('teacher_assignments.subject_id', 'bs.subject_id')->selectRaw('1')->toBase());
        }

        return $query;
    }

    public static function subjects(User $actor): Builder
    {
        $query = ExamSubject::query();
        if ($actor->role === 'Admin') {
            return $query->whereHas('examClass', fn ($q) => $q->whereIn('session_id', AcademicRecordReads::query(AcademicSession::class, $actor)->select('academic_sessions.id')));
        }

        return $query->whereExists(TeacherAssignment::currentFor($actor)->whereColumn('teacher_assignments.class_id', 'exam_subjects.class_id')->whereColumn('teacher_assignments.subject_id', 'exam_subjects.subject_id')->selectRaw('1')->toBase());
    }

    public static function sections(User $actor, ExamSubject $subject): Query
    {
        $query = DB::table('marks as access_ps')->where('access_ps.exam_subject_id', $subject->id)->whereExists(self::subjects($actor)->whereKey($subject->id)->selectRaw('1')->toBase())->select('access_ps.section_label')->distinct();
        if ($actor->role !== 'Admin') {
            $query->whereIn('access_ps.section_label', TeacherAssignment::currentFor($actor)->where('class_id', $subject->class_id)->where('subject_id', $subject->subject_id)->select('teacher_assignments.section_label'));
        }

        return $query;
    }

    public static function allowed(User $actor, ExamSubject $subject, string $sectionLabel): bool
    {
        return $subject->exists && SectionLabel::normalize($sectionLabel) === $sectionLabel && self::sections($actor, $subject)->where('access_ps.section_label', $sectionLabel)->exists();
    }

    public static function roster(User $actor, ExamSubject $subject, string $sectionLabel): Query
    {
        $query = DB::table('marks as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->join('exam_classes as ec', 'ec.id', '=', 'ps.exam_class_id')->where('ps.exam_subject_id', $subject->id)->where('ps.section_label', $sectionLabel)->where('p.roster_status', 'Included')->whereNotNull('ec.roster_confirmed_at');
        if (! self::allowed($actor, $subject, $sectionLabel)) {
            $query->whereRaw('1=0');
        }

        return $query->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.student_code')) AS student_code, JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.full_name')) AS full_name")->addSelect(['ps.id as mark_id', 'p.roll_snapshot', 'ps.revision', 'ps.status', 'ps.correction_authorized_at', 'ps.review_reason', 'ps.theory_mark', 'ps.practical_mark', 'ps.theory_absent', 'ps.practical_absent']);
    }
}
