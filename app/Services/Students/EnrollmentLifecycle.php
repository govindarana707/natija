<?php

namespace App\Services\Students;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\ClassProgressionRule;
use App\Models\Cohort;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Academic\SessionWriteGuard;
use App\Services\Results\ExactArithmetic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class EnrollmentLifecycle
{
    public function execute(int $actorId, int $version, array $data, bool $preview = false): array
    {
        return DB::transaction(function () use ($actorId, $version, $data, $preview): array {
            $actor = SessionWriteGuard::actor($actorId, $version);
            abort_unless(in_array($data['operation'], ['transfer', 'promotion', 'repetition', 'completion', 'graduation'], true) && count($data['entries']) >= 1 && count($data['entries']) <= 100 && (count($data['entries']) === 1 || $data['operation'] === 'promotion'), 422);
            $fingerprint = hash('sha256', ExactArithmetic::canonical($data));
            $receipt = AuditEvent::where('actor_id', $actorId)->where('action', 'enrollment.lifecycle_applied')->where('correlation_id', $data['request_key'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->after_data['fingerprint'], $fingerprint), 409, 'Request key already used for a different operation.');

                return json_decode(ExactArithmetic::canonical($receipt->after_data['outcome']), true, 512, JSON_THROW_ON_ERROR);
            }
            $ids = array_column($data['entries'], 'enrollment_id');
            abort_unless(count(array_unique($ids)) === count($ids), 422, 'Duplicate enrollment rows.');
            $hints = Enrollment::whereIn('id', $ids)->orderBy('id')->get();
            abort_unless($hints->count() === count($ids), 404);
            $students = Student::whereIn('id', $hints->pluck('student_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $destinationCohort = isset($data['cohort_id']) ? Cohort::findOrFail($data['cohort_id']) : null;
            $destinationOffering = $destinationCohort?->classOffering;
            $sessionIds = $hints->pluck('session_id')->push($destinationOffering?->session_id)->filter()->unique()->sort()->values();
            $sessions = AcademicSession::whereIn('id', $sessionIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($hints->pluck('session_id')->unique()->count() === 1, 422, 'A batch must share its source session.');
            $offeringIds = $hints->pluck('class_offering_id')->push($destinationOffering?->id)->filter()->unique()->sort()->values();
            $offerings = ClassOffering::whereIn('id', $offeringIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $cohorts = Cohort::whereIn('id', $hints->pluck('cohort_id')->push($destinationCohort?->id)->filter()->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked = Enrollment::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $today = now('Asia/Kathmandu')->toDateString();
            $outcome = [];
            $configs = [];
            foreach ($data['entries'] as $row) {
                $entry = $locked->get($row['enrollment_id']);
                $student = $students->get($entry->student_id);
                $source = $sessions->get($entry->session_id);
                $offering = $offerings->get($entry->class_offering_id);
                abort_unless($entry->revision === (int) $row['expected_revision'] && $entry->status === 'Active' && $source->status === 'Active' && $student->status === 'Active' && $entry->starts_on->toDateString() <= $today && $entry->ends_on === null && $entry->confirmed_at && $entry->confirmed_at <= now(), 409, 'Current activated source, Active identity/session and matching revision required.');
                abort_unless($offering->lifecycle_configuration_revision === (int) $row['configuration_revision'], 409, 'Lifecycle configuration changed.');
                $entry->setRelation('classOffering', $offering);
                $end = $source->ends_on->toDateString();
                $readiness = null;
                $rule = null;
                if ($data['operation'] === 'transfer') {
                    abort_unless($today >= $source->starts_on->toDateString() && $today <= $end && $entry->starts_on->toDateString() < $today, 409, 'Transfer cannot close an enrollment started today or fall outside session dates.');
                    app(EnrollmentReadiness::class)->transfer($entry, $today);
                    $end = CarbonImmutable::parse($today)->subDay()->toDateString();
                } else {
                    abort_unless($today > $end, 409, 'The academic period must have ended.');
                    $readiness = app(EnrollmentReadiness::class)->yearEnd($entry);
                    if (in_array($data['operation'], ['promotion', 'graduation'], true)) {
                        $rule = ClassProgressionRule::where('progression_policy_id', $offering->progression_policy_id)->where('class_id', $offering->class_id)->whereHas('policy', fn ($q) => $q->whereNotNull('approved_at'))->first();
                        abort_unless($rule, 409, 'Explicit approved progression is required.');
                        abort_unless($readiness['final']->result_status === 'Pass', 409, 'A current passing final result is required.');
                        abort_unless($data['operation'] === 'graduation' ? $rule->is_final_class : ! $rule->is_final_class, 409, 'Progression/final-class eligibility does not match.');
                    }
                }
                $destination = null;
                if (in_array($data['operation'], ['transfer', 'promotion', 'repetition'], true)) {
                    abort_unless($destinationCohort && $destinationOffering, 422, 'Select a destination cohort.');
                    $dest = $offerings->get($destinationOffering->id);
                    $cohort = $cohorts->get($destinationCohort->id);
                    $target = $sessions->get($dest->session_id);
                    abort_unless($dest->status === 'Active' && $cohort->status === 'Active' && in_array($target->status, ['Planned', 'Active'], true), 409, 'Eligible Active destination required.');
                    $start = $data['operation'] === 'transfer' ? $today : $data['starts_on'];
                    abort_unless($start >= $target->starts_on->toDateString() && $start <= $target->ends_on->toDateString() && $start >= $student->admission_date->toDateString() && $start > $end, 422, 'Invalid destination start date.');
                    if ($data['operation'] === 'transfer') {
                        abort_unless($dest->id === $offering->id && $cohort->id !== $entry->cohort_id, 422, 'Transfer stays within session/class and changes cohort.');
                    } else {
                        $next = AcademicSession::where('starts_on', '>', $source->ends_on->toDateString())->whereIn('status', ['Planned', 'Active'])->orderBy('starts_on')->orderBy('id')->first();
                        abort_unless($next && $next->id === $target->id && $dest->class_id === ($data['operation'] === 'promotion' ? $rule->next_class_id : $offering->class_id), 409, 'Use the next chronological eligible session and approved destination class.');
                    }
                    abort_if(Enrollment::where('student_id', $student->id)->where('session_id', $target->id)->whereKeyNot($entry->id)->whereIn('status', ['Pending', 'Active'])->exists(), 409, 'Destination already has a Pending/Active enrollment.');
                    if ($target->id !== $source->id) {
                        abort_if(Enrollment::where('student_id', $student->id)->where('session_id', $target->id)->exists(), 409, 'Historical reentry remains gated.');
                    }
                    $destination = ['session_id' => $target->id, 'class_offering_id' => $dest->id, 'cohort_id' => $cohort->id, 'starts_on' => $start, 'status' => $target->status === 'Active' && $start <= $today ? 'Active' : 'Pending'];
                }
                $item = ['source_enrollment_id' => $entry->id, 'source_revision' => $entry->revision, 'source_offering_id' => $offering->id, 'ends_on' => $end, 'status' => ['transfer' => 'Transferred', 'promotion' => 'Promoted', 'repetition' => 'Repeated', 'completion' => 'Completed', 'graduation' => 'Graduated'][$data['operation']], 'destination' => $destination];
                $configs[] = ['offering_id' => $offering->id, 'configuration_revision' => $offering->lifecycle_configuration_revision, 'progression_policy_id' => $offering->progression_policy_id, 'year_end_plan_id' => $offering->year_end_plan_id, 'result_revisions' => $readiness['revisions'] ?? []];
                if (! $preview) {
                    $entry->forceFill(['status' => $item['status'], 'ends_on' => $end, 'revision' => $entry->revision + 1])->save();
                    if ($destination) {
                        $roll = app(EnrollStudent::class)->reserve($student, $cohorts->get($destination['cohort_id']), $actor, $row, $data['request_key']);
                        $destEntry = Enrollment::forceCreate($destination + ['student_id' => $student->id, 'previous_enrollment_id' => $entry->id, 'roll_allocation_id' => $roll->id, 'change_kind' => ['transfer' => 'Transfer', 'promotion' => 'Promotion', 'repetition' => 'Repeat'][$data['operation']], 'change_reason' => $data['reason'], 'confirmed_by' => $actor->id, 'confirmed_at' => now()]);
                        $item['destination_enrollment_id'] = $destEntry->id;
                        AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'student.enrolled', 'entity_type' => 'Enrollment', 'entity_id' => $destEntry->id, 'correlation_id' => $data['request_key'], 'reason' => $data['reason'], 'after_data' => $destEntry->only(['student_id', 'session_id', 'class_offering_id', 'cohort_id', 'roll_allocation_id', 'status', 'revision']), 'occurred_at' => now()]);
                    }
                    AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'student.lifecycle_'.$data['operation'], 'entity_type' => 'Enrollment', 'entity_id' => $entry->id, 'correlation_id' => $data['request_key'], 'reason' => $data['reason'], 'after_data' => $item, 'occurred_at' => now()]);
                }
                $outcome[] = $item;
            }
            if (! $preview) {
                AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'enrollment.lifecycle_applied', 'entity_type' => 'AcademicSession', 'entity_id' => $hints->first()->session_id, 'correlation_id' => $data['request_key'], 'reason' => $data['reason'], 'after_data' => ['fingerprint' => $fingerprint, 'operation' => $data['operation'], 'source_offering_ids' => $hints->pluck('class_offering_id')->unique()->values()->all(), 'configurations' => $configs, 'outcome' => $outcome], 'occurred_at' => now()]);
            }

            return json_decode(ExactArithmetic::canonical($outcome), true, 512, JSON_THROW_ON_ERROR);
        }, 3);
    }
}
