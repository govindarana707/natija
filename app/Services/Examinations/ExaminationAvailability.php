<?php

namespace App\Services\Examinations;

use App\Models\Examination;
use Illuminate\Support\Facades\DB;

class ExaminationAvailability
{
    public function rows(Examination $exam): array
    {
        $examClasses = $exam->examClasses()
            ->with(['schoolClass:id,session_id,name,section_mode,status', 'examSubjects' => fn ($q) => $q->orderBy('code_snapshot')->orderBy('id')])
            ->orderBy('id')
            ->get();

        $subjectIds = $examClasses->flatMap->examSubjects->pluck('id')->all();
        if ($subjectIds === []) {
            return [];
        }

        $stats = DB::table('marks as ps')
            ->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')
            ->join('exam_subjects as es', 'es.id', '=', 'ps.exam_subject_id')
            ->whereIn('ps.exam_subject_id', $subjectIds)
            ->where('p.roster_status', 'Included')
            ->groupBy('ps.exam_subject_id', 'ps.section_label')
            ->select([
                'ps.exam_subject_id',
                'ps.section_label',
                DB::raw('COUNT(*) as student_count'),
                DB::raw('SUM(CASE WHEN (es.theory_max IS NULL OR ps.theory_mark IS NOT NULL OR ps.theory_absent = 1) AND (es.practical_max IS NULL OR ps.practical_mark IS NOT NULL OR ps.practical_absent = 1) THEN 1 ELSE 0 END) as entered_count'),
                DB::raw("SUM(ps.status = 'Submitted') as submitted_count"),
                DB::raw("SUM(ps.status = 'Verified') as verified_count"),
                DB::raw("SUM(ps.status = 'Returned') as returned_count"),
            ])
            ->get()
            ->groupBy('exam_subject_id');

        $classIds = $examClasses->pluck('class_id')->unique()->all();
        $masterSubjectIds = $examClasses->flatMap->examSubjects->pluck('subject_id')->unique()->all();
        $nowUtc = now('UTC')->format('Y-m-d H:i:s.u');
        $assignments = DB::table('teacher_assignments as ta')
            ->join('users as u', 'u.id', '=', 'ta.teacher_user_id')
            ->whereIn('ta.class_id', $classIds)
            ->whereIn('ta.subject_id', $masterSubjectIds)
            ->where('ta.status', 'Active')
            ->where('ta.starts_at', '<=', $nowUtc)
            ->where(fn ($q) => $q->whereNull('ta.ends_at')->orWhere('ta.ends_at', '>', $nowUtc))
            ->select(['ta.class_id', 'ta.subject_id', 'ta.section_label', 'u.full_name', 'u.teacher_code'])
            ->get()
            ->groupBy(fn ($row) => $row->class_id.'|'.$row->subject_id.'|'.$row->section_label);

        $rows = [];
        foreach ($examClasses as $examClass) {
            foreach ($examClass->examSubjects as $subject) {
                $eligibility = null;
                $subjectStats = $stats->get($subject->id, collect());
                $sections = $subjectStats->isNotEmpty() ? $subjectStats : collect([(object) [
                    'section_label' => '',
                    'student_count' => 0,
                    'entered_count' => 0,
                    'submitted_count' => 0,
                    'verified_count' => 0,
                    'returned_count' => 0,
                ]]);

                foreach ($sections as $stat) {
                    $key = $examClass->class_id.'|'.$subject->subject_id.'|'.$stat->section_label;
                    $teacherNames = $assignments->get($key, collect())
                        ->map(fn ($t) => $t->full_name.' ('.$t->teacher_code.')')
                        ->implode(', ');
                    $rows[] = [
                        'exam_class' => $examClass,
                        'subject' => $subject,
                        'class_name' => $examClass->schoolClass->name,
                        'section_label' => $stat->section_label,
                        'teacher' => $teacherNames !== '' ? $teacherNames : 'Unassigned',
                        'ends_at_ktm' => $subject->ends_at?->setTimezone('Asia/Kathmandu')->format('Y-m-d H:i').' NPT',
                        'has_schedule' => $subject->starts_at !== null && $subject->ends_at !== null,
                        'eligibility' => $eligibility,
                        'student_count' => (int) $stat->student_count,
                        'entered_count' => (int) $stat->entered_count,
                        'submitted_count' => (int) $stat->submitted_count,
                        'verified_count' => (int) $stat->verified_count,
                        'returned_count' => (int) $stat->returned_count,
                    ];
                }
            }
        }

        return $rows;
    }
}
