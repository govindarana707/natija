<?php

namespace App\Services\Students;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\Enrollment;
use App\Models\IdentifierSequence;
use App\Models\RollAllocation;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnrollStudent
{
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['enrollment' => $message])->errorBag('enrollment');
    }

    public function apply(int $actorId, int $version, int $studentId, array $data, ?int $enrollmentId = null): Enrollment
    {
        return DB::transaction(function () use ($actorId, $version, $studentId, $data, $enrollmentId): Enrollment {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('create', Enrollment::class);
            $student = Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
            $existing = $enrollmentId ? Enrollment::whereKey($enrollmentId)->where('student_id', $studentId)->firstOrFail() : null;
            $scope = $existing ? $existing->only(['session_id', 'class_offering_id', 'cohort_id']) : $data;
            $session = AcademicSession::whereKey($scope['session_id'])->lockForUpdate()->firstOrFail();
            $offering = ClassOffering::whereKey($scope['class_offering_id'])->where('session_id', $session->id)->lockForUpdate()->firstOrFail();
            $cohort = Cohort::whereKey($scope['cohort_id'])->where('class_offering_id', $offering->id)->lockForUpdate()->firstOrFail();
            $entry = $existing ? Enrollment::whereKey($existing->id)->lockForUpdate()->firstOrFail() : null;
            if ($student->status !== 'Active' || $offering->status !== 'Active' || $cohort->status !== 'Active' || ! in_array($session->status, ['Planned', 'Active'], true)) {
                $this->fail('Active identity/offering/cohort and a Planned or Active session are required.');
            }
            $start = $entry ? $entry->starts_on->format('Y-m-d') : $data['starts_on'];
            if ($start < $session->starts_on->format('Y-m-d') || $start > $session->ends_on->format('Y-m-d') || $start < $student->admission_date->format('Y-m-d')) {
                $this->fail('Entry date must be within session dates and on/after admission.');
            }
            $today = now('Asia/Kathmandu')->format('Y-m-d');
            if (Enrollment::where('student_id', $studentId)->where('session_id', $session->id)->whereIn('status', ['Pending', 'Active'])->when($entry, fn ($q) => $q->whereKeyNot($entry->id))->exists()) {
                $this->fail('A Pending or Active enrollment already exists for this student/session.');
            }
            $correlation = (string) Str::uuid();
            if ($entry) {
                Gate::forUser($actor)->authorize('activate', $entry);
                if ($session->status !== 'Active' || $start > $today) {
                    $this->fail('Activation requires an Active session and an eligible business date.');
                }
                if (! $entry->roll_allocation_id || ! RollAllocation::whereKey($entry->roll_allocation_id)->where('student_id', $studentId)->where('cohort_id', $cohort->id)->exists()) {
                    $this->fail('A matching roll reservation is required.');
                }
                $before = $entry->only(['status', 'revision']);
                $entry->status = 'Active';
                $entry->revision++;
                $entry->confirmed_by = $actor->id;
                $entry->confirmed_at = now();
                $entry->save();
            } else {
                if (Enrollment::where('student_id', $studentId)->where('session_id', $session->id)->exists()) {
                    $this->fail('Historical reentry requires a separate approved workflow.');
                }
                $roll = $this->reserve($student, $cohort, $actor, $data, $correlation);
                $entry = Enrollment::forceCreate(['student_id' => $studentId, 'session_id' => $session->id, 'class_offering_id' => $offering->id, 'cohort_id' => $cohort->id, 'roll_allocation_id' => $roll->id, 'change_kind' => 'Entry', 'status' => $session->status === 'Active' && $start <= $today ? 'Active' : 'Pending', 'starts_on' => $start, 'change_reason' => $data['change_reason'], 'confirmed_by' => $actor->id, 'confirmed_at' => now()])->refresh();
                $before = null;
            }
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $existing ? 'student.enrollment_activated' : 'student.enrolled', 'entity_type' => 'Enrollment', 'entity_id' => $entry->id, 'correlation_id' => $correlation, 'reason' => $entry->change_reason, 'before_data' => $before, 'after_data' => $entry->only(['student_id', 'session_id', 'class_offering_id', 'cohort_id', 'roll_allocation_id', 'status', 'revision']), 'occurred_at' => now()]);

            return $entry;
        }, 3);
    }

    public function reserve(Student $student, Cohort $cohort, User $actor, array $data, string $correlation): RollAllocation
    {
        if ($data['roll_mode'] === 'Manual') {
            $old = RollAllocation::where('cohort_id', $cohort->id)->where('roll_number', $data['roll_number'])->first();
            if ($old) {
                if ($old->student_id !== $student->id) {
                    $this->fail('That roll is permanently reserved to another student.');
                }

                return $old;
            }
        }
        $seq = IdentifierSequence::where('kind', 'Roll')->where('scope_key', 'cohort:'.$cohort->id)->lockForUpdate()->first();
        if (! $seq) {
            if (RollAllocation::where('cohort_id', $cohort->id)->exists()) {
                $this->fail('Existing reservations require approved sequence reconciliation.');
            }$seq = IdentifierSequence::forceCreate(['kind' => 'Roll', 'scope_key' => 'cohort:'.$cohort->id, 'next_number' => 1]);
        }
        $number = $data['roll_mode'] === 'Manual' ? (int) $data['roll_number'] : $seq->next_number;
        if ($number < $seq->next_number || $number > 9999 || $number < 1) {
            $this->fail('Rolls must be forward-only within 1–9999; the sequence may be exhausted.');
        }
        if (RollAllocation::where('cohort_id', $cohort->id)->whereRaw('CAST(roll_number AS UNSIGNED)>=?', [$seq->next_number])->exists()) {
            $this->fail('Roll sequence is inconsistent; reconciliation is required.');
        }
        $roll = RollAllocation::forceCreate(['cohort_id' => $cohort->id, 'student_id' => $student->id, 'roll_number' => (string) $number, 'allocation_mode' => $data['roll_mode'], 'allocated_by' => $actor->id, 'allocated_at' => now()]);
        $seq->next_number = $number + 1;
        $seq->save();
        AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'student.roll_reserved', 'entity_type' => 'RollAllocation', 'entity_id' => $roll->id, 'correlation_id' => $correlation, 'after_data' => $roll->only(['student_id', 'cohort_id', 'roll_number', 'allocation_mode']), 'occurred_at' => now()]);

        return $roll;
    }
}
