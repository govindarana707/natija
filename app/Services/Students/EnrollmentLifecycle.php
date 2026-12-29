<?php

namespace App\Services\Students;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Academic\SessionWriteGuard;
use App\Support\ExactArithmetic;
use App\Support\SectionLabel;
use Illuminate\Support\Facades\DB;

class EnrollmentLifecycle
{
    public function execute(int $actorId, int $version, array $data, bool $preview = false): array
    {
        return DB::transaction(function () use ($actorId, $version, $data, $preview) {
            $actor = SessionWriteGuard::actor($actorId, $version);
            abort_unless(in_array($data['operation'], ['promotion', 'repetition', 'completion', 'graduation'], true) && count($data['entries']) === 1, 422, 'Choose one enrollment and an approved next-session outcome.');
            $fingerprint = hash('sha256', ExactArithmetic::canonical($data));
            $receipt = AuditEvent::where('action', 'enrollment.lifecycle_applied')->where('actor_id', $actor->id)->where('correlation_id', $data['request_key'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->after_data['fingerprint'], $fingerprint), 409, 'Conflicting request key.');

                return $receipt->after_data['outcome'];
            }
            $input = $data['entries'][0];
            $entry = Enrollment::whereKey($input['enrollment_id'])->lockForUpdate()->firstOrFail();
            $student = Student::whereKey($entry->student_id)->lockForUpdate()->firstOrFail();
            $source = AcademicSession::whereKey($entry->session_id)->lockForUpdate()->firstOrFail();
            $class = SchoolClass::whereKey($entry->class_id)->lockForUpdate()->firstOrFail();
            $entry->setRelation('schoolClass', $class);
            abort_unless($preview || ($data['source_class_revision'] ?? null) === $class->revision, 409, 'Progression configuration changed after preview.');
            abort_unless($entry->revision === (int) $input['expected_revision'] && $entry->status === 'Active' && $entry->ends_on === null && $entry->confirmed_at && $student->status === 'Active' && $source->status === 'Active' && now('Asia/Kathmandu')->toDateString() > $source->ends_on->toDateString(), 409, 'A current Active source after its academic period is required.');
            $needsPass = in_array($data['operation'], ['promotion', 'graduation'], true);
            $readiness = app(EnrollmentReadiness::class)->yearEnd($entry, $needsPass);
            if ($data['operation'] === 'graduation') {
                abort_unless($class->is_final_class, 409, 'Graduation requires a final class.');
            }
            $destination = null;
            $outcome = ['enrollment_id' => $entry->id, 'operation' => $data['operation'], 'source_class_id' => $class->id, 'source_class_revision' => $class->revision, 'result_evidence' => $readiness['revisions']];
            if (in_array($data['operation'], ['promotion', 'repetition'], true)) {
                $destination = SchoolClass::whereKey($data['class_id'] ?? null)->lockForUpdate()->firstOrFail();
                $target = AcademicSession::whereKey($destination->session_id)->lockForUpdate()->firstOrFail();
                abort_unless($preview || ($data['destination_class_revision'] ?? null) === $destination->revision, 409, 'Destination class changed after preview.');
                $next = AcademicSession::where('starts_on', '>', $source->ends_on)->orderBy('starts_on')->value('id');
                abort_unless($target->id === $next && in_array($target->status, ['Planned', 'Active'], true) && $destination->status === 'Active', 409, 'Select an Active class in the next academic session.');
                $sectionLabel = SectionLabel::forClass($destination, $data['section_label'] ?? '');
                $start = $data['starts_on'] ?? '';
                abort_unless($start >= $target->starts_on->toDateString() && $start <= $target->ends_on->toDateString() && ! Enrollment::where('student_id', $student->id)->where('session_id', $target->id)->exists(), 409, 'Choose an eligible date with no existing destination enrollment.');
                $outcome['destination'] = ['class_id' => $destination->id, 'section_label' => $sectionLabel, 'starts_on' => $start, 'expected_revision' => $destination->revision];
            }
            if ($preview) {
                return [$outcome];
            }
            $entry->forceFill(['status' => ['promotion' => 'Promoted', 'repetition' => 'Repeated', 'completion' => 'Completed', 'graduation' => 'Graduated'][$data['operation']], 'ends_on' => $source->ends_on, 'revision' => $entry->revision + 1])->save();
            if ($destination) {
                $roll = app(EnrollStudent::class)->reserve($student, $destination, $sectionLabel, $actor, $input, $data['request_key']);
                $new = Enrollment::forceCreate(['student_id' => $student->id, 'session_id' => $target->id, 'class_id' => $destination->id, 'section_label' => $sectionLabel, 'previous_enrollment_id' => $entry->id, 'roll_allocation_id' => $roll->id, 'change_kind' => $data['operation'] === 'promotion' ? 'Promotion' : 'Repeat', 'status' => $target->status === 'Active' && $start <= now('Asia/Kathmandu')->toDateString() ? 'Active' : 'Pending', 'starts_on' => $start, 'change_reason' => $data['reason'], 'confirmed_by' => $actor->id, 'confirmed_at' => now()]);
                $outcome['destination_enrollment_id'] = $new->id;
            }
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'enrollment.lifecycle_applied', 'entity_type' => 'Enrollment', 'entity_id' => $entry->id, 'correlation_id' => $data['request_key'], 'reason' => $data['reason'], 'after_data' => ['fingerprint' => $fingerprint, 'source_class_id' => $class->id, 'configuration_used' => $readiness['revisions'] ? 1 : 0, 'operation' => $data['operation'], 'outcome' => [$outcome]]]);

            return [$outcome];
        }, 3);
    }
}
