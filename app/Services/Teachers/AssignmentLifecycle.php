<?php

namespace App\Services\Teachers;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Support\SectionLabel;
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
            $teachers = Teacher::whereIn('id', [$hint->teacher_user_id, $data['replacement_teacher_user_id'] ?? $hint->teacher_user_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $teacher = $teachers->get($hint->teacher_user_id);
            abort_unless($teacher, 409);
            $session = AcademicSession::whereKey(SchoolClass::whereKey($hint->class_id)->value('session_id'))->lockForUpdate()->firstOrFail();
            $offering = SchoolClass::whereKey($hint->class_id)->lockForUpdate()->firstOrFail();
            $sectionLabel = SectionLabel::forClass($offering, $hint->section_label);
            $subject = $hint->subject_id === null ? null : Subject::whereKey($hint->subject_id)->lockForUpdate()->firstOrFail();
            abort_if(! $subject && ! in_array($data['action'], ['end', 'reassign'], true), 409);
            $row = TeacherAssignment::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($row->only(['teacher_user_id', 'class_id', 'section_label', 'subject_id']) === $hint->only(['teacher_user_id', 'class_id', 'section_label', 'subject_id']), 409);
            abort_unless($row->updated_at->format('Y-m-d H:i:s.u') === $data['expected_updated_at'], 409, 'Assignment changed. Refresh before retrying.');
            if (in_array($data['action'], ['end', 'reassign'], true)) {
                if ($subject) {
                    app(AssignmentMarksReadiness::class)->check($row->class_id, $row->section_label, $row->subject_id, $data['action'] === 'end');
                }
                $handoff = now('UTC')->toImmutable();
                $today = $handoff->setTimezone('Asia/Kathmandu')->toDateString();
                abort_unless($row->status === 'Active' && $row->starts_at < $handoff && ($row->ends_at === null || $row->ends_at > $handoff), 409, 'Assignment is not currently effective.');
                if ($session->status !== 'Active' || $today < $session->starts_on->toDateString() || $today > $session->ends_on->toDateString() || $offering->status !== 'Active' || ($subject && ! $subject->is_active)) {
                    throw ValidationException::withMessages(['assignment' => 'Active academic scope and current session dates are required.']);
                }
                $replacement = null;
                $before = $row->only(['status', 'ends_at', 'teacher_user_id', 'class_id', 'section_label', 'subject_id']);
                if ($data['action'] === 'reassign') {
                    $next = $teachers->get((int) $data['replacement_teacher_user_id']);
                    if (! $next || $next->id === $teacher->id || $next->employment_status !== 'Active' || (! $subject && $next->status !== 'Active')) {
                        throw ValidationException::withMessages(['replacement_teacher_user_id' => 'Select a different Active replacement teacher.']);
                    }
                    $overlap = TeacherAssignment::where('class_id', $row->class_id)->where('section_label', $row->section_label)->where('subject_id', $row->subject_id)->whereKeyNot($row->id)->where('status', '<>', 'Cancelled')->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $handoff));
                    if ($row->ends_at) {
                        $overlap->where('starts_at', '<', $row->ends_at);
                    }
                    if ($overlap->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['assignment' => 'Another responsibility overlaps the handoff interval.']);
                    }
                    $replacement = new TeacherAssignment;
                    $replacement->forceFill($row->only(['class_id', 'section_label', 'subject_id', 'ends_at']) + ['teacher_user_id' => $next->id, 'starts_at' => $handoff, 'status' => 'Active', 'reason' => $data['reason'], 'assigned_by' => $actor->id]);
                }
                $row->forceFill(['status' => 'Ended', 'ends_at' => $handoff])->save();
                $replacement?->save();
                AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'teacher.assignment_'.$data['action'], 'entity_type' => 'TeacherAssignment', 'entity_id' => $row->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => $before, 'after_data' => ['status' => 'Ended', 'handoff_at' => $handoff->format('Y-m-d H:i:s.u'), 'replacement_assignment_id' => $replacement?->id, 'replacement_teacher_user_id' => $replacement?->teacher_user_id, 'reason' => $data['reason']], 'occurred_at' => $handoff]);

                return;
            }
            abort_unless($row->status === 'Planned', 409, 'Only a Planned assignment may be activated or cancelled.');
            if ($data['action'] === 'activate') {
                $today = now('Asia/Kathmandu')->toDateString();
                $valid = $session->status === 'Active' && $today >= $session->starts_on->toDateString() && $today <= $session->ends_on->toDateString()
                    && $teacher->employment_status === 'Active' && $offering->status === 'Active' && $subject->is_active
                    && $row->starts_at <= now('UTC') && ($row->ends_at === null || $row->ends_at > now('UTC'))
                    && $row->starts_at->setTimezone('Asia/Kathmandu')->toDateString() >= $session->starts_on->toDateString()
                    && ($row->ends_at === null || $row->ends_at->setTimezone('Asia/Kathmandu')->toDateString() <= $session->ends_on->toDateString());
                if (! $valid) {
                    throw ValidationException::withMessages(['assignment' => 'Activation requires current Active resources and an effective interval within the Active session.']);
                }
                $overlap = TeacherAssignment::where('class_id', $row->class_id)->where('section_label', $row->section_label)->where('subject_id', $row->subject_id)->whereKeyNot($row->id)->where('status', '<>', 'Cancelled')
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
