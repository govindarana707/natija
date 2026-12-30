<?php

namespace App\Services\Teachers;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AssignmentMarksReadiness
{
    public function check(int $offering, string $sectionLabel, int $subject, bool $ending): void
    {
        foreach (['exam_subjects', 'exam_classes', 'exam_participants', 'marks', 'result_runs', 'publications'] as $table) {
            abort_unless(Schema::hasTable($table), 409, 'Marks readiness schema is unavailable.');
        }
        $subjects = ExamSubject::where('class_id', $offering)->where('subject_id', $subject)->orderBy('id')->get();
        $relevant = [];
        $required = [];
        foreach ($subjects as $subject) {
            $hasRoster = DB::table('marks as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->where('ps.exam_subject_id', $subject->id)->where('ps.section_label', $sectionLabel)->where('p.roster_status', 'Included')->exists();
            if ($hasRoster) {
                $required[] = $subject->id;
            }
            if ($hasRoster || Mark::where('exam_subject_id', $subject->id)->where('section_label', $sectionLabel)->exists()) {
                $relevant[] = $subject->exam_class_id;
            }
        }
        $examIds = ExamClass::whereIn('id', $relevant)->select('exam_id');
        Examination::whereIn('id', $examIds)->orderBy('id')->lockForUpdate()->get(['id']);
        $classes = ExamClass::whereIn('id', $relevant)->orderBy('id')->lockForUpdate()->get();
        foreach ($classes as $class) {
            abort_if($class->resultRuns()->lockForUpdate()->exists() || $class->publications()->lockForUpdate()->exists(), 409, 'Processed/published scope requires deferred correction/invalidation services.');
        }
        $marks = Mark::whereIn('exam_subject_id', $subjects->pluck('id'))->where('section_label', $sectionLabel)->orderBy('id')->lockForUpdate()->get();
        if ($ending) {
            foreach ($required as $id) {
                $rows = $marks->where('exam_subject_id', $id);
                if ($rows->isEmpty() || $rows->contains(fn ($row) => ! in_array($row->status, ['Submitted', 'Verified'], true))) {
                    throw ValidationException::withMessages(['assignment' => 'Required Pending, Draft or Returned marks prevent ending this responsibility.']);
                }
            }
        }
    }
}
