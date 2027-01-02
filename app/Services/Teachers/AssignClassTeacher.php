<?php

namespace App\Services\Teachers;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Support\SectionLabel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AssignClassTeacher
{
    public function assign(int $actorId, int $version, array $data): TeacherAssignment
    {
        return DB::transaction(function () use ($actorId, $version, $data) {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($actorId)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('create', TeacherAssignment::class);
            $teacher = Teacher::whereKey($data['teacher_user_id'])->lockForUpdate()->firstOrFail();
            $session = AcademicSession::whereKey($data['session_id'])->lockForUpdate()->firstOrFail();
            $class = SchoolClass::whereKey($data['class_id'])->where('session_id', $session->id)->lockForUpdate()->firstOrFail();
            $label = SectionLabel::forClass($class, $data['section_label'] ?? '');
            $start = now('UTC');
            $today = $start->copy()->timezone('Asia/Kathmandu')->toDateString();
            if ($session->status !== 'Active' || $class->status !== 'Active' || $today < $session->starts_on->toDateString()
                || $today > $session->ends_on->toDateString()) {
                throw ValidationException::withMessages(['class_id' => 'Select an active class in the current academic session.']);
            }
            if ($teacher->status !== 'Active' || $teacher->employment_status !== 'Active') {
                throw ValidationException::withMessages(['teacher_user_id' => 'Select an active teacher account.']);
            }
            $current = TeacherAssignment::where('class_id', $class->id)->where('section_label', $label)
                ->whereNull('subject_id')->where('status', 'Active')->lockForUpdate()->first();
            if ($current) {
                throw ValidationException::withMessages(['assignment' => 'This section already has a class teacher. Use Reassign.']);
            }
            $assignment = TeacherAssignment::forceCreate([
                'teacher_user_id' => $teacher->id, 'class_id' => $class->id, 'section_label' => $label,
                'subject_id' => null, 'starts_at' => $start, 'ends_at' => null, 'status' => 'Active',
                'reason' => $data['reason'], 'assigned_by' => $actor->id,
            ]);
            AuditEvent::forceCreate([
                'actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'teacher.class_assigned',
                'entity_type' => 'TeacherAssignment', 'entity_id' => $assignment->id,
                'correlation_id' => (string) Str::uuid(), 'reason' => $data['reason'],
                'after_data' => $assignment->only(['teacher_user_id', 'class_id', 'section_label', 'subject_id', 'status'])
                    + ['session_id' => $session->id, 'starts_at' => $start->format('Y-m-d H:i:s.u')],
                'occurred_at' => $start,
            ]);

            return $assignment;
        }, 3);
    }
}
