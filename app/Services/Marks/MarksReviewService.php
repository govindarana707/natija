<?php

namespace App\Services\Marks;

use App\Models\MarksSubmission;
use App\Services\Examinations\ExaminationMutation;

class MarksReviewService
{
    public function __construct(private MarksEntryService $entries) {}

    public function review(int $actorId, int $version, array $data): void
    {
        $this->entries->withScope($actorId, $version, $data, function ($actor, $assignment, $exam, $class, $subject, $sectionLabel, $config, $roster, $batch, $entries) use ($data): void {
            abort_unless($batch->current_submission_id === (int) $data['submission_id'], 409, 'Current submission changed.');
            $header = MarksSubmission::whereKey($batch->current_submission_id)->lockForUpdate()->firstOrFail();
            abort_unless($header->status === 'Submitted' && $header->draft_revision === $batch->draft_revision, 409, 'Submission changed or already reviewed.');
            if ($data['action'] === 'verify') {
                $snapshots = $header->marks()->orderBy('id')->lockForUpdate()->get();
                $this->entries->valid($snapshots->pluck('participant_subject_id')->sort()->values()->all() === $roster->pluck('id')->sort()->values()->all(), 'Submission does not exactly cover the applicable roster.');
                foreach ($snapshots as $snapshot) {
                    $values = $this->entries->values($snapshot->only(['theory_mark', 'practical_mark', 'theory_absent', 'practical_absent']), null, $config);
                    foreach (['theory', 'practical'] as $part) {
                        if ($config[$part]['max'] !== null) {
                            $this->entries->valid($values[$part.'_mark'] !== null || $values[$part.'_absent'], 'Missing required marks cannot be verified.');
                        }
                    }
                }
            }
            $status = $data['action'] === 'verify' ? 'Verified' : 'Returned';
            $header->forceFill(['status' => $status, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_reason' => $data['reason']])->save();
            $batch->status = $status;
            $batch->save();
            $class->source_revision++;
            $class->save();
            app(ExaminationMutation::class)->audit($actor, $data['action'] === 'verify' ? 'marks.verified' : 'marks.returned', 'MarksSubmission', $header->id, ['batch_id' => $batch->id, 'draft_revision' => $batch->draft_revision, 'reason' => $data['reason']]);
        }, true);
    }
}
