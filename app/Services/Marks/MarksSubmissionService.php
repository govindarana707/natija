<?php

namespace App\Services\Marks;

use App\Models\MarksSubmission;
use App\Models\SubmittedMark;
use App\Services\Examinations\ExaminationMutation;

class MarksSubmissionService
{
    public function __construct(private MarksEntryService $entries) {}

    public function submit(int $actorId, int $version, array $data): void
    {
        $this->entries->valid(in_array($data['confirmed'] ?? null, [true, 1, '1', 'yes', 'on', 'true'], true), 'Explicit submission confirmation is required.');
        $this->entries->withScope($actorId, $version, $data, function ($actor, $assignment, $exam, $class, $subject, $sectionLabel, $config, $roster, $batch, $entries): void {
            abort_unless($batch && $batch->status === 'Draft', 409, 'Save a draft before explicit submission.');
            $this->entries->valid($entries->count() === $roster->count(), 'Every applicable student needs a complete saved entry before submission.');
            $snapshots = [];
            foreach ($roster as $participantSubject) {
                $entry = $entries->get($participantSubject->id);
                $this->entries->valid($entry !== null, 'A saved student entry is missing.');
                $values = $this->entries->values([], $entry, $config);
                foreach (['theory', 'practical'] as $component) {
                    if ($config[$component]['max'] !== null) {
                        $this->entries->valid($values[$component.'_mark'] !== null || $values[$component.'_absent'], 'Required marks remain missing; zero and explicit absence are accepted.');
                    }
                }
                $snapshots[] = $values + ['batch_id' => $batch->id, 'marks_entry_id' => $entry->id, 'participant_subject_id' => $participantSubject->id, 'author_id' => $entry->created_by, 'last_editor_id' => $entry->last_modified_by];
            }
            $submission = MarksSubmission::forceCreate(['batch_id' => $batch->id, 'submission_no' => $batch->last_submission_no + 1, 'draft_revision' => $batch->draft_revision, 'status' => 'Submitted', 'submitted_by' => $actor->id, 'submitted_at' => now()]);
            foreach ($snapshots as $snapshot) {
                SubmittedMark::forceCreate($snapshot + ['submission_id' => $submission->id]);
            }
            $batch->forceFill(['status' => 'Submitted', 'current_submission_id' => $submission->id, 'last_submission_no' => $submission->submission_no])->save();
            $class->source_revision++;
            $class->save();
            app(ExaminationMutation::class)->audit($actor, 'marks.submitted', 'MarksSubmission', $submission->id, ['batch_id' => $batch->id, 'draft_revision' => $batch->draft_revision, 'submission_no' => $submission->submission_no, 'student_count' => count($snapshots)]);
        });
    }
}
