<?php

namespace App\Services\Students;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\Enrollment;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WithdrawEnrollment
{
    public function apply(int $actorId, int $version, int $studentId, int $id, array $data): void
    {
        DB::transaction(function () use ($actorId, $version, $studentId, $id, $data): void {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('create', Enrollment::class);
            Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
            $scope = Enrollment::whereKey($id)->where('student_id', $studentId)->firstOrFail();
            $session = AcademicSession::whereKey($scope->session_id)->lockForUpdate()->firstOrFail();
            ClassOffering::whereKey($scope->class_offering_id)->lockForUpdate()->firstOrFail();
            Cohort::whereKey($scope->cohort_id)->lockForUpdate()->firstOrFail();
            $entry = Enrollment::whereKey($id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('withdraw', $entry);
            $today = now('Asia/Kathmandu')->format('Y-m-d');
            if ($entry->revision !== (int) $data['expected_revision'] || $session->status !== 'Active' || $today < $session->starts_on->format('Y-m-d') || $today > $session->ends_on->format('Y-m-d') || $today < $entry->starts_on->format('Y-m-d')) {
                throw ValidationException::withMessages(['enrollment' => 'Withdrawal requires a current Active session, eligible date and unchanged enrollment revision.'])->errorBag('enrollment');
            }
            $before = $entry->only(['status', 'ends_on', 'revision']);
            $entry->status = 'Withdrawn';
            $entry->ends_on = $today;
            $entry->revision++;
            $entry->save();
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'student.withdrawn', 'entity_type' => 'Enrollment', 'entity_id' => $id, 'correlation_id' => (string) Str::uuid(), 'reason' => $data['reason'], 'before_data' => $before, 'after_data' => ['status' => 'Withdrawn', 'ends_on' => $today, 'revision' => $entry->revision], 'occurred_at' => now()]);
        }, 3);
    }
}
