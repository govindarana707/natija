<?php

namespace App\Services\Results;

use App\Models\Publication;
use App\Models\ResultAccessGrant;
use App\Models\ResultLookupKey;
use App\Services\Examinations\ExaminationMutation;
use Illuminate\Support\Facades\Gate;

class PublicationService
{
    public function __construct(private ExaminationMutation $mutation, private ResultProcessingService $results, private LookupIndex $index) {}

    public function apply(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        abort_unless(in_array($data['action'] ?? null, ['publish', 'withdraw'], true) && filter_var($data['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) && is_string($data['reason'] ?? null) && trim($data['reason']) !== '', 422);
        if ($data['action'] === 'publish') {
            abort_unless(filter_var($data['backup_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) && is_string($data['backup_reference'] ?? null) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D', $data['backup_reference']), 422, 'A fresh manual backup attestation is required.');
        }
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_exam_revision'], function ($exam, $actor) use ($classId, $data): void {
            abort_unless($data['action'] === 'withdraw' ? in_array($exam->status, ['Processing', 'Completed', 'Archived'], true) : $exam->status === 'Processing', 409, 'Ordinary publication is unavailable in terminal states.');
            if ($exam->status === 'Archived') {
                abort_unless(in_array($data['withdrawal_category'] ?? null, ['incorrect', 'unauthorized', 'privacy'], true), 422, 'Exceptional archival withdrawal requires its exposure category.');
            }
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            $run = $class->resultRuns()->whereKey($data['run_id'])->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('publish', $run);
            abort_unless($class->source_revision === (int) $data['source_revision'] && $class->configuration_revision === (int) $data['configuration_revision'] && $class->roster_revision === (int) $data['roster_revision'] && ($class->current_publication_id ?? 0) === (int) $data['current_publication_id'] && $class->grant_epoch === (int) $data['grant_epoch'], 409, 'Publication/source changed.');
            $old = $class->current_publication_id;
            if ($data['action'] === 'withdraw') {
                abort_unless($old && Publication::whereKey($old)->where('result_run_id', $run->id)->where('exam_class_id', $class->id)->exists(), 409, 'Select the current published revision.');
                $next = null;
            } else {
                abort_unless($run->verified_at !== null && $run->verified_by !== null && $run->verified_source_revision === $class->source_revision, 409, 'Separate current verification is required.');
                $this->results->assertCurrentOutput($class, $run);
                abort_if($class->publications()->where('result_run_id', $run->id)->exists(), 409, 'This immutable run was already published.');
                $this->index->keys();
                $publication = Publication::forceCreate(['exam_class_id' => $class->id, 'result_run_id' => $run->id, 'supersedes_publication_id' => $old, 'published_by' => $actor->id, 'published_at' => now(), 'reason' => $data['reason'], 'template_version' => 'NATIJA-A4-v1']);
                $next = $publication->id;
            }
            // Delete only derived current indexes; academic publication/result history is append-only.
            $ids = $class->publications()->pluck('id');
            ResultLookupKey::whereIn('publication_id', $ids)->delete();
            ResultAccessGrant::whereIn('publication_id', $ids)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => $next ? 'publication_replaced' : 'publication_withdrawn']);
            if ($next) {
                $this->index->populate($publication);
            }
            $class->forceFill(['current_publication_id' => $next, 'grant_epoch' => $class->grant_epoch + 1])->save();
            $this->mutation->audit($actor, $next ? 'results.published' : 'results.withdrawn', 'ExamClass', $class->id, ['withdrawal_category' => $data['withdrawal_category'] ?? null, 'previous_publication_id' => $old, 'publication_id' => $next, 'result_run_id' => $run->id, 'source_revision' => $run->source_revision, 'reason' => $data['reason'], 'manual_backup_attestation' => $next ? ['reference' => $data['backup_reference'], 'actor_id' => $actor->id, 'attested_at' => now()->toISOString(), 'result_run_id' => $run->id] : null]);
        }, $data['action'] === 'withdraw');
    }
}
