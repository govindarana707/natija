<?php

namespace App\Services\Results;

use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Mark;
use App\Models\SchoolProfile;
use App\Models\StudentResult;
use App\Models\User;
use App\Services\Examinations\ExaminationMutation;
use App\Services\Marks\MarksEntryService;
use App\Support\MarksDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PublishedCorrection
{
    private const COMPONENTS = ['theory_mark', 'practical_mark', 'theory_absent', 'practical_absent'];

    public function __construct(
        private ExaminationMutation $mutation,
        private MarksEntryService $entry,
        private ResultProcessingService $results,
        private LookupIndex $lookup,
    ) {}

    public function authorize(User $actor, ExamClass $class): void
    {
        Gate::forUser($actor)->authorize('publish', [StudentResult::class, $class]);
        abort_unless($class->allowsPublishedCorrection(), 409, 'A current publication in an active session is required.');
    }

    public function preview(User $actor, Mark $mark, array $input): array
    {
        return $this->review($actor, $mark, $input, null);
    }

    public function confirm(User $actor, Mark $mark, array $preview, array $confirmation): void
    {
        abort_unless(($preview['actor'] ?? null) === $actor->id && $preview['mark'] === $mark->id
            && $preview['version'] === $actor->auth_version && $preview['expires'] >= time(), 409, 'Preview expired.');
        abort_unless(filter_var($confirmation['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN), 422);
        PublicationService::requireBackup($confirmation);
        $this->review($actor, $mark, $preview['input'], $confirmation, $preview['seals']);
    }

    // Both requests acquire the normal school/exam locks. Only a confirmed review advances revisions.
    private function review(User $user, Mark $target, array $input, ?array $confirmation, ?array $expected = null): array
    {
        $preview = [];
        $this->mutation->run($user->id, $user->auth_version, $target->examClass->exam_id, (int) $input['exam_revision'],
            function ($exam, $actor) use ($target, $input, $confirmation, $expected, &$preview) {
                $class = $exam->examClasses()->whereKey($target->exam_class_id)->lockForUpdate()->firstOrFail();
                $this->authorize($actor, $class);
                abort_if(SchoolProfile::findOrFail(1)->lookup_maintenance, 409);
                $mark = $class->marks()->whereKey($target->id)->lockForUpdate()->firstOrFail();
                abort_unless($mark->status === 'Verified' && $mark->revision === (int) $input['mark_revision']
                    && $class->revision === (int) $input['class_revision'], 409, 'Refresh the published marks.');
                $this->results->assertCurrentOutput($class);
                $records = $class->studentResults()->orderBy('participant_id')->get()->keyBy('participant_id');
                $school = $records->first()->document()['school'];
                $proposal = $this->propose($mark, $actor, $input);
                [, $outputs] = $this->results->replacement($class, $school, $proposal);
                $seals = array_map(fn ($row) => bin2hex($row['document_digest']), $outputs);
                if ($confirmation === null) {
                    $ticket = ['actor' => $actor->id, 'version' => $actor->auth_version, 'mark' => $mark->id,
                        'expires' => time() + 900, 'input' => $input, 'seals' => $seals];
                    $preview = compact('ticket', 'proposal', 'records', 'outputs');

                    return false;
                }

                abort_unless($expected === $seals && $class->backup_reference !== $confirmation['backup_reference'], 409, 'Refresh preview and supply fresh backup evidence.');
                $this->replace($actor, $class, $mark, $proposal, $records, $school, $seals, $confirmation['backup_reference']);

                return true;
            });

        return $preview;
    }

    private function propose(Mark $mark, User $actor, array $input): Mark
    {
        $reason = trim($input['reason']);
        $values = $this->entry->values($input, null, MarksDecimal::configuration($mark->examSubject));
        $proposal = clone $mark;
        $proposal->forceFill($values + ['review_reason' => $reason, 'revision' => $mark->revision + 1,
            'reviewed_by' => $actor->id, 'last_editor_id' => $actor->id, 'reviewed_at' => now()]);
        if ($reason === '' || mb_strlen($reason) > 1000 || $proposal->only(self::COMPONENTS) === $mark->only(self::COMPONENTS)) {
            throw ValidationException::withMessages(['reason' => 'Change a component and give a correction reason.']);
        }

        return $proposal;
    }

    private function replace(User $actor, ExamClass $class, Mark $mark, Mark $proposal, Collection $records, array $school, array $seals, string $backup): void
    {
        $key = (string) Str::uuid();
        $reason = $proposal->review_reason;
        $at = $proposal->reviewed_at;
        $audit = static function (string $action, $model, array $before, array $after) use ($actor, $key, $reason, $at): AuditEvent {
            return AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'correlation_id' => $key,
                'entity_type' => class_basename($model), 'entity_id' => $model->id, 'action' => $action,
                'reason' => $reason, 'before_data' => $before, 'after_data' => $after, 'occurred_at' => $at]);
        };
        $scores = static fn (Mark $row) => $row->only(['revision', 'status', 'theory_mark', 'practical_mark', 'last_editor_id', 'reviewed_by', 'review_reason'])
            + ['theory_absent' => (int) $row->theory_absent, 'practical_absent' => (int) $row->practical_absent,
                'reviewed_at' => $row->reviewed_at->format('Y-m-d H:i:s.u')];
        $event = $audit('marks.published_corrected', $mark, $scores($mark) + ['audit_id' => $mark->audit_id,
            'source_revision' => $class->source_revision, 'generation' => $class->result_generation], $scores($proposal));
        $proposal->audit_id = $event->id;
        $proposal->saveOrFail();

        // Preserve the exact publication header, including earlier verification and backup evidence.
        $before = $class->getAttributes();
        $before['input_digest'] = strtoupper(bin2hex($class->input_digest));
        $class->source_revision++;
        [$digest, $outputs] = $this->results->replacement($class, $school);
        foreach ($outputs as $id => $row) {
            abort_unless($seals[$id] === bin2hex($row['document_digest']), 409, 'Recalculated class differs from preview.');
            $result = $records->get($id);
            $original = $result->document();
            $audit('results.superseded', $result, [
                'generation' => $class->result_generation, 'digest' => strtoupper(bin2hex($result->document_digest)),
                'sealed' => Crypt::encryptString(json_encode($original, JSON_THROW_ON_ERROR)),
            ], ['generation' => $class->result_generation + 1, 'digest' => strtoupper($seals[$id])]);
            if (! hash_equals($row['document_digest'], $result->document_digest)) {
                $result->forceFill($row)->saveOrFail();
            }
        }

        $class->forceFill([
            'revision' => $class->revision + 1, 'result_generation' => $class->result_generation + 1,
            'grant_epoch' => $class->grant_epoch + 1, 'processing_request_key' => $key, 'input_digest' => $digest,
            'processed_by' => $actor->id, 'processed_at' => $at, 'processed_source_revision' => $class->source_revision,
            'verified_by' => $actor->id, 'verified_at' => $at, 'verified_source_revision' => $class->source_revision,
            'published_by' => $actor->id, 'published_at' => $at, 'publication_reason' => $reason,
            'backup_reference' => $backup, 'correction_event_id' => $event->id,
        ]);
        $audit('results.republished', $class, $before, ['input_digest' => strtoupper(bin2hex($digest)),
            'backup_reference' => $backup, 'result_generation' => $class->result_generation, 'grant_epoch' => $class->grant_epoch,
            'source_revision' => $class->source_revision, 'correction_event_id' => $event->id,
            'backup_confirmed' => true, 'confirmed_at' => $at->toISOString(), 'request_key' => $key]);
        $class->saveOrFail();
        $this->results->assertCurrentOutput($class->refresh());
        $this->lookup->populate($class);
        SessionGrants::revokeResults('exam_class_id', $class->id);
    }
}
