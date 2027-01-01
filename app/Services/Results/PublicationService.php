<?php

namespace App\Services\Results;

use App\Models\SchoolProfile;
use App\Models\StudentResult;
use App\Services\Examinations\ExaminationMutation;
use Illuminate\Support\Facades\Gate;

class PublicationService
{
    public function __construct(private ExaminationMutation $mutation, private ResultProcessingService $results, private LookupIndex $index) {}

    public static function requireBackup(array $data): void
    {
        abort_unless(filter_var($data['backup_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) && is_string($data['backup_reference'] ?? null) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D', $data['backup_reference']), 422, 'A fresh manual backup attestation is required.');
    }

    public function apply(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        abort_unless(in_array($data['action'] ?? null, ['publish', 'withdraw'], true) && filter_var($data['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) && is_string($data['reason'] ?? null) && trim($data['reason']) !== '', 422);
        if ($data['action'] === 'publish') {
            self::requireBackup($data);
        }
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_exam_revision'], function ($exam, $actor) use ($classId, $data): void {
            abort_unless($data['action'] === 'withdraw' ? in_array($exam->status, ['Processing', 'Completed', 'Archived'], true) : $exam->status === 'Processing', 409, 'Ordinary publication is unavailable in terminal states.');
            if ($exam->status === 'Archived') {
                abort_unless(in_array($data['withdrawal_category'] ?? null, ['incorrect', 'unauthorized', 'privacy'], true), 422, 'Exceptional archival withdrawal requires its exposure category.');
            }
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('publish', [StudentResult::class, $class]);
            abort_unless($class->source_revision === (int) $data['source_revision'] && $class->configuration_revision === (int) $data['configuration_revision']
              && $class->roster_revision === (int) $data['roster_revision'] && $class->result_generation === (int) $data['result_generation']
              && $class->grant_epoch === (int) $data['grant_epoch'] && $class->revision === (int) $data['class_revision'], 409, 'Refresh class publication status.');
            $publish = $data['action'] === 'publish';
            $category = $data['withdrawal_category'] ?? null;
            $reason = trim($data['reason']);
            $values = ['grant_epoch' => $class->grant_epoch + 1, 'revision' => $class->revision + 1];
            if ($publish) {
                abort_if(SchoolProfile::findOrFail(1)->lookup_maintenance, 409);
                abort_unless($class->result_state === 'Verified' && ! $class->published_at && $class->verified_source_revision === $class->source_revision, 409, 'Separate current verification required.');
                $this->results->assertCurrentOutput($class);
                $values += ['result_state' => 'Published', 'published_by' => $actor->id, 'published_at' => now(), 'publication_reason' => $reason,
                    'template_version' => 'NATIJA-A4-v1', 'backup_reference' => $data['backup_reference']];
            } else {
                abort_unless($class->isPublished(), 409, 'Only a current publication can be withdrawn.');
                abort_unless(in_array($category, ['incorrect', 'unauthorized', 'privacy'], true), 422, 'Withdrawal category required.');
                $values += ['result_state' => 'Withdrawn', 'withdrawn_by' => $actor->id, 'withdrawn_at' => now(), 'withdrawal_reason' => $reason, 'withdrawal_category' => $category];
                $class->studentResults()->update(LookupIndex::CLEARED);
                SessionGrants::revokeResults('exam_class_id', $class->id);
            }
            $class->forceFill($values)->save();
            if ($publish) {
                $this->index->populate($class);
            }
            $this->mutation->audit($actor, $publish ? 'results.published' : 'results.withdrawn', 'ExamClass', $class->id, [
                'state' => $class->result_state, 'generation' => $class->result_generation, 'grant_epoch' => $class->grant_epoch,
                'withdrawal_category' => $category, 'source_revision' => $class->source_revision, 'reason' => $reason,
                'manual_backup_attestation' => $publish ? ['reference' => $data['backup_reference'], 'actor_id' => $actor->id, 'attested_at' => now()->toISOString(), 'exam_class_id' => $classId, 'result_generation' => $class->result_generation] : null]);
        }, $data['action'] === 'withdraw');
    }
}
