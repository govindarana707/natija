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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssignmentLifecycle
{
    public function change(int $actorId, int $version, int $id, array $data): void
    {
        DB::transaction(function () use ($actorId, $version, $id, $data): void {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('create', TeacherAssignment::class);
            $hint = TeacherAssignment::findOrFail($id);
            $teacher = Teacher::whereKey($hint->teacher_id)->lockForUpdate()->firstOrFail();
            $session = AcademicSession::whereKey(ClassOffering::whereKey($hint->class_offering_id)->value('session_id'))->lockForUpdate()->firstOrFail();
            $offering = ClassOffering::whereKey($hint->class_offering_id)->lockForUpdate()->firstOrFail();
            $cohort = Cohort::whereKey($hint->cohort_id)->where('class_offering_id', $offering->id)->lockForUpdate()->firstOrFail();
            $subject = SubjectOffering::whereKey($hint->subject_offering_id)->where('class_offering_id', $offering->id)->lockForUpdate()->firstOrFail();
            $row = TeacherAssignment::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($row->only(['teacher_id', 'class_offering_id', 'cohort_id', 'subject_offering_id']) === $hint->only(['teacher_id', 'class_offering_id', 'cohort_id', 'subject_offering_id']), 409);
            abort_unless($row->updated_at->format('Y-m-d H:i:s.u') === $data['expected_updated_at'], 409, 'Assignment changed. Refresh before retrying.');
            if (in_array($data['action'], ['end', 'reassign'], true)) {
                abort(409, 'Marks readiness and locked correction services are unavailable. No responsibility was changed.');
            }
            abort_unless($row->status === 'Planned', 409, 'Only a Planned assignment may be activated or cancelled.');
            if ($data['action'] === 'activate') {
                $today = now('Asia/Kathmandu')->toDateString();
                $valid = $session->status === 'Active' && $today >= $session->starts_on->toDateString() && $today <= $session->ends_on->toDateString()
                    && $teacher->employment_status === 'Active' && $offering->status === 'Active' && $cohort->status === 'Active' && $subject->is_active
                    && $row->starts_at <= now('UTC') && ($row->ends_at === null || $row->ends_at > now('UTC'))
                    && $row->starts_at->setTimezone('Asia/Kathmandu')->toDateString() >= $session->starts_on->toDateString()
                    && ($row->ends_at === null || $row->ends_at->setTimezone('Asia/Kathmandu')->toDateString() <= $session->ends_on->toDateString());
                if (! $valid) {
                    throw ValidationException::withMessages(['assignment' => 'Activation requires current Active resources and an effective interval within the Active session.']);
                }
                $overlap = TeacherAssignment::where('cohort_id', $row->cohort_id)->where('subject_offering_id', $row->subject_offering_id)->whereKeyNot($row->id)->where('status', '<>', 'Cancelled')
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $row->starts_at));
                if ($row->ends_at) {
                    $overlap->where('starts_at', '<', $row->ends_at);
                }
                if ($overlap->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['assignment' => 'Another responsibility overlaps this exact teaching scope.']);
                }
            }
            $before = $row->only(['status']);
            $row->status = $data['action'] === 'activate' ? 'Active' : 'Cancelled';
            $row->save();
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'teacher.assignment_'.$data['action'], 'entity_type' => 'TeacherAssignment', 'entity_id' => $row->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => $before, 'after_data' => ['status' => $row->status, 'reason' => $data['reason']], 'occurred_at' => now()]);
        }, 3);
    }
}
