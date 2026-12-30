<?php

namespace App\Services\Students;

use App\Models\Enrollment;
use App\Models\ExamClass;
use App\Models\StudentResult;
use App\Services\Results\PublishedReadiness;

class EnrollmentReadiness
{
    public function yearEnd(Enrollment $entry, bool $requirePass = false): array
    {
        $classes = $entry->schoolClass->examClasses()->with('examination')->orderBy('id')->lockForUpdate()->get();
        foreach ($classes as $class) {
            abort_unless(in_array($class->examination->status, ['Completed', 'Archived'], true), 409, 'Resolve every source-class examination before progression.');
        }
        $sourceId = $entry->schoolClass->progression_exam_class_id;
        $result = null;
        $revisions = [];
        if ($requirePass && $sourceId) {
            $class = ExamClass::whereKey($sourceId)->where('class_id', $entry->class_id)->where('session_id', $entry->session_id)->lockForUpdate()->firstOrFail();
            app(PublishedReadiness::class)->classResult($class);
            $participant = $class->participants()->where('student_id', $entry->student_id)->where('roster_status', 'Included')->lockForUpdate()->first();
            abort_unless($participant, 409, 'Selected progression examination requires Included participation.');
            $result = StudentResult::where('exam_class_id', $class->id)->where('participant_id', $participant->id)->sole();
            $revisions = [['exam_class_id' => $class->id, 'source_revision' => $class->source_revision, 'result_generation' => $class->result_generation, 'grant_epoch' => $class->grant_epoch]];
        }
        if ($requirePass) {
            abort_unless($result && $result->result_status === 'Pass', 409, 'A current selected Published Pass result is required.');
        }

        return ['final' => $result, 'revisions' => $revisions];
    }
}
