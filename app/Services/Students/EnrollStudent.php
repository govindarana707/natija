<?php

namespace App\Services\Students;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use App\Support\SectionLabel;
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
            $scope = $existing ? $existing->only(['session_id', 'class_id', 'section_label']) : $data;
            $session = AcademicSession::whereKey($scope['session_id'])->lockForUpdate()->firstOrFail();
            $offering = SchoolClass::whereKey($scope['class_id'])->where('session_id', $session->id)->lockForUpdate()->firstOrFail();
            $sectionLabel = SectionLabel::forClass($offering, $scope['section_label']);
            $entry = $existing ? Enrollment::whereKey($existing->id)->lockForUpdate()->firstOrFail() : null;
            if ($student->status !== 'Active' || $offering->status !== 'Active' || ! in_array($session->status, ['Planned', 'Active'], true)) {
                $this->fail('Active student/class and a Planned or Active session are required.');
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
                $before = $entry->only(['status', 'revision']);
                $entry->status = 'Active';
                $entry->revision++;
                $entry->confirmed_by = $actor->id;
                $entry->confirmed_at = now();
                $entry->save();
            } else {
                if (Enrollment::where('student_id', $studentId)->where('session_id', $session->id)->exists()) {
                    $this->fail('Only one enrollment per student/session is permitted, including withdrawn records.');
                }
                $roll = $this->allocate($offering, $sectionLabel, $actor, $data);
                $entry = Enrollment::forceCreate(['student_id' => $studentId, 'session_id' => $session->id, 'class_id' => $offering->id, 'section_label' => $sectionLabel, 'change_kind' => 'Entry', 'status' => $session->status === 'Active' && $start <= $today ? 'Active' : 'Pending', 'starts_on' => $start, 'change_reason' => $data['change_reason'], 'confirmed_by' => $actor->id, 'confirmed_at' => now()] + $roll)->refresh();
                $before = null;
            }
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $existing ? 'student.enrollment_activated' : 'student.enrolled', 'entity_type' => 'Enrollment', 'entity_id' => $entry->id, 'correlation_id' => $correlation, 'reason' => $entry->change_reason, 'before_data' => $before, 'after_data' => $entry->only(['student_id', 'session_id', 'class_id', 'section_label', 'roll_number', 'allocation_mode', 'status', 'revision']), 'occurred_at' => now()]);

            return $entry;
        }, 3);
    }

    /** Allocate fields for a real enrollment inserted in this same transaction. */
    public function allocate(SchoolClass $class, string $sectionLabel, User $actor, array $data): array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Roll allocation requires the enrollment transaction.');
        }
        // Both entry and progression hold school then class locks before allocating.
        abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
        $class = SchoolClass::whereKey($class->id)->lockForUpdate()->firstOrFail();
        $sectionLabel = SectionLabel::forClass($class, $sectionLabel);
        $scope = fn () => Enrollment::where('class_id', $class->id)->where('section_label', $sectionLabel);
        $anchor = $scope()->whereNotNull('roll_next_number')->lockForUpdate()->first();
        if (! $anchor && $scope()->exists()) {
            $this->fail('Enrollment roll counter is missing; allocation stopped.');
        }
        $next = $anchor?->roll_next_number ?? 1;
        if (! in_array($data['roll_mode'] ?? null, ['Manual', 'Automatic'], true)) {
            $this->fail('Choose Manual or Automatic roll allocation.');
        }
        $manual = $data['roll_number'] ?? '';
        if ($data['roll_mode'] === 'Manual' && ! preg_match('/^[1-9][0-9]{0,3}$/D', (string) $manual)) {
            $this->fail('A canonical roll within 1–9999 is required.');
        }
        $number = $data['roll_mode'] === 'Manual' ? (int) $manual : $next;
        if ($scope()->where('roll_number', (string) $number)->exists()) {
            $this->fail('That roll is permanently reserved in this class/section.');
        }
        if ($number < $next || $number > 9999 || $number < 1) {
            $this->fail('Rolls must advance within 1–9999; skipped rolls are not reused.');
        }
        if ($scope()->whereRaw('CAST(roll_number AS UNSIGNED)>=?', [$next])->exists()) {
            $this->fail('Enrollment roll counter is inconsistent; allocation stopped.');
        }
        if ($anchor) {
            $anchor->roll_next_number = $number + 1;
            $anchor->save();
        }

        return ['roll_number' => (string) $number, 'allocation_mode' => $data['roll_mode'], 'allocated_by' => $actor->id, 'allocated_at' => now(), 'roll_next_number' => $anchor ? null : $number + 1];
    }
}
