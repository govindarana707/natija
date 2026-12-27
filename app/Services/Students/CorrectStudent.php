<?php

namespace App\Services\Students;

use App\Models\AuditEvent;
use App\Models\Enrollment;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CorrectStudent
{
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['reason' => $message])->errorBag('studentCorrection');
    }

    public function apply(int $actorId, int $version, int $id, array $data): Student
    {
        return DB::transaction(function () use ($actorId, $version, $id, $data): Student {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('access-admin-portal');
            $student = Student::whereKey($id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('correct', $student);
            if ($student->identity_revision !== (int) $data['expected_revision']) {
                $this->fail('Student identity changed; reload before correcting.');
            }
            if ($student->resultAccessGrants()->exists() || $student->examParticipants()->whereHas('studentResults', fn ($q) => $q->whereHas('lookupKeys')->orWhereHas('resultRun.publication'))->exists()) {
                $this->fail('Published-result or lookup/access dependencies require downstream rekey/invalidation services. Correction is unavailable.');
            }
            if (Enrollment::where('student_id', $id)->where('starts_on', '<', $data['admission_date'])->exists()) {
                $this->fail('Corrected admission date would invalidate historical enrollment eligibility.');
            }
            $fields = ['full_name', 'dob', 'gender', 'admission_date', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email'];
            $student->fill(array_intersect_key($data, array_flip($fields)));
            $changed = array_values(array_intersect(array_keys($student->getDirty()), $fields));
            if (! $changed) {
                $this->fail('No identity/contact changes were supplied.');
            }
            $revision = $student->identity_revision;
            $student->identity_revision = $revision + 1;
            $student->save();
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'student.identity_corrected', 'entity_type' => 'Student', 'entity_id' => $id, 'correlation_id' => (string) Str::uuid(), 'reason' => $data['reason'], 'before_data' => ['identity_revision' => $revision], 'after_data' => ['identity_revision' => $student->identity_revision, 'changed_fields' => $changed], 'occurred_at' => now()]);

            return $student;
        }, 3);
    }
}
