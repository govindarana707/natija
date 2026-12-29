<?php

namespace App\Services\Teachers;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\SchoolProfile;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreatePlannedAssignment
{
    public function create(int $actorId, int $version, array $data): TeacherAssignment
    {
        return DB::transaction(function () use ($actorId, $version, $data): TeacherAssignment {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('create', TeacherAssignment::class);
            $teacher = Teacher::whereKey($data['teacher_user_id'])->lockForUpdate()->firstOrFail();
            $sessionId = ClassOffering::whereKey($data['class_offering_id'])->value('session_id');
            $session = AcademicSession::whereKey($sessionId)->lockForUpdate()->firstOrFail();
            $offering = ClassOffering::whereKey($data['class_offering_id'])->lockForUpdate()->firstOrFail();
            $cohort = Cohort::whereKey($data['cohort_id'])->where('class_offering_id', $offering->id)->lockForUpdate()->firstOrFail();
            $subject = SubjectOffering::whereKey($data['subject_offering_id'])->where('class_offering_id', $offering->id)->lockForUpdate()->firstOrFail();
            if ($offering->session_id !== $session->id || ! in_array($session->status, ['Planned', 'Active'], true)
                || $teacher->employment_status !== 'Active' || $offering->status !== 'Active' || $cohort->status !== 'Active' || ! $subject->is_active) {
                throw ValidationException::withMessages(['assignment' => 'Historical or inactive resources cannot receive new assignments.']);
            }
            $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s', $data['starts_at'], 'UTC');
            $end = empty($data['ends_at']) ? null : CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s', $data['ends_at'], 'UTC');
            if ($end && $end <= $start) {
                throw ValidationException::withMessages(['ends_at' => 'End must be after start.']);
            }
            if ($start < now('UTC') || $start->setTimezone('Asia/Kathmandu')->toDateString() < $session->starts_on->toDateString()
                || $start->setTimezone('Asia/Kathmandu')->toDateString() > $session->ends_on->toDateString()
                || ($end && $end->setTimezone('Asia/Kathmandu')->toDateString() > $session->ends_on->toDateString())) {
                throw ValidationException::withMessages(['starts_at' => 'No backdating. The responsibility interval must be within session dates (Kathmandu).']);
            }
            $overlap = TeacherAssignment::where('cohort_id', $cohort->id)->where('subject_offering_id', $subject->id)->where('status', '<>', 'Cancelled')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start));
            if ($end) {
                $overlap->where('starts_at', '<', $end);
            }
            if ($overlap->orderBy('id')->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['assignment' => 'This teaching scope already has an overlapping responsibility interval.']);
            }
            $assignment = TeacherAssignment::forceCreate([
                'teacher_user_id' => $teacher->id, 'class_offering_id' => $offering->id, 'cohort_id' => $cohort->id,
                'subject_offering_id' => $subject->id, 'starts_at' => $start, 'ends_at' => $end,
                'status' => 'Planned', 'reason' => $data['reason'], 'assigned_by' => $actor->id,
            ]);
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'teacher.assignment_planned', 'entity_type' => 'TeacherAssignment', 'entity_id' => $assignment->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => null, 'after_data' => $assignment->only(['teacher_user_id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'starts_at', 'ends_at', 'status', 'reason']), 'occurred_at' => now()]);

            return $assignment;
        }, 3);
    }
}
