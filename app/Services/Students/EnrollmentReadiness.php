<?php

namespace App\Services\Students;

use App\Models\Enrollment;
use App\Models\ExamClass;
use App\Models\StudentResult;
use App\Services\Results\PublishedReadiness;

class EnrollmentReadiness
{
    public function yearEnd(Enrollment $entry): array
    {
        $plan = $entry->classOffering->yearEndPlan;
        abort_unless($plan && $plan->approved_at && $plan->class_offering_id === $entry->class_offering_id, 409, 'Explicit approved required/final examinations are missing.');
        $members = $plan->exams()->orderBy('exam_class_id')->get();
        abort_unless($members->isNotEmpty() && $members->where('is_final', true)->count() === 1, 409, 'Exactly one designated final examination is required.');
        $final = null;
        $revisions = [];
        foreach ($members as $member) {
            $class = ExamClass::whereKey($member->exam_class_id)->where('class_offering_id', $entry->class_offering_id)->where('session_id', $entry->session_id)->lockForUpdate()->firstOrFail();
            $run = app(PublishedReadiness::class)->classResult($class);
            $participant = $class->participants()->where('student_id', $entry->student_id)->lockForUpdate()->first();
            abort_unless($participant, 409, 'Missing required examination participation.');
            if ($participant->roster_status === 'Excluded') {
                abort_unless(! $member->is_final && trim($participant->reason ?? '') !== '' && $participant->recorded_by, 409, 'Final examination requires actual Included participation; other exclusions require explicit recorded approval.');
            } else {
                abort_unless($participant->roster_status === 'Included', 409);
                $result = StudentResult::where('result_run_id', $run->id)->where('participant_id', $participant->id)->sole();
                if ($member->is_final) {
                    $final = $result;
                }
            }
            $revisions[] = ['exam_class_id' => $class->id, 'source_revision' => $class->source_revision, 'result_run_id' => $run->id, 'publication_id' => $class->current_publication_id];
        }
        abort_unless($final, 409, 'Published final result required.');

        return ['final' => $final, 'revisions' => $revisions, 'year_end_plan_id' => $plan->id];
    }

    public function transfer(Enrollment $entry, string $today): void
    {
        abort_if($entry->subjectChoices()->whereNull('ended_at')->exists(), 409, 'Optional-choice transfer requires an approved carryover/cutover workflow.');
        $classes = ExamClass::where('session_id', $entry->session_id)->where('class_offering_id', $entry->class_offering_id)->orderBy('id')->lockForUpdate()->get();
        foreach ($classes as $class) {
            $participant = $class->participants()->where('student_id', $entry->student_id)->first();
            $date = $class->examination->starts_on->toDateString();
            if (! $participant && $date > $today) {
                continue;
            }
            if (! $participant && $date < $entry->starts_on->toDateString()) {
                continue;
            }
            abort_unless($class->roster_confirmed_at && $participant, 409, 'Affected draft examination eligibility is unresolved.');
            app(PublishedReadiness::class)->classResult($class);
        }
    }
}
