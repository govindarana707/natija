<?php

namespace App\Services\Students;

use App\Models\AuditEvent;
use App\Models\Enrollment;
use App\Models\ExamClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\Results\LookupIndex;
use App\Services\Results\LookupKeyMaintenance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
            if ($student->examParticipants()->whereHas('examination', fn ($e) => $e->where('status', 'Archived'))->whereHas('examClass', fn ($c) => $c->whereNotNull('published_at'))->exists()) {
                $this->fail('Archived publication identity dependencies require the separately approved exceptional recovery workflow.');
            }
            $publicDependencies = $student->resultAccessGrants()->exists() || $student->examParticipants()->whereHas('examClass', fn ($c) => $c->whereNotNull('published_at'))->exists();
            if ($publicDependencies) {
                try {
                    app(LookupIndex::class)->keys();
                } catch (HttpExceptionInterface) {
                    $this->fail('Published identity correction requires valid dedicated lookup-key configuration.');
                }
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
            $classes = ExamClass::whereIn('id', $student->examParticipants()->select('exam_class_id'))->orderBy('id')->lockForUpdate()->get();
            $revision = $student->identity_revision;
            $student->identity_revision = $revision + 1;
            $student->save();
            foreach ($classes as $class) {
                // Student identity changes never rewrite the frozen roster or academic source.
                if (! $class->hasOutput()) {
                    $class->source_revision++;
                    $class->save();
                }
            }
            $rekeyed = $publicDependencies ? app(LookupKeyMaintenance::class)->rekeyStudent($student) : 0;
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'student.identity_corrected', 'entity_type' => 'Student', 'entity_id' => $id, 'correlation_id' => (string) Str::uuid(), 'reason' => $data['reason'], 'before_data' => ['identity_revision' => $revision], 'after_data' => ['identity_revision' => $student->identity_revision, 'changed_fields' => $changed, 'invalidated_exam_classes' => $classes->pluck('id')->all(), 'rekeyed_lookup_rows' => $rekeyed], 'occurred_at' => now()]);

            return $student;
        }, 3);
    }
}
