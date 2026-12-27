<?php

namespace App\Services\Students;

use App\Models\AuditEvent;
use App\Models\IdentifierSequence;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterStudent
{
    public function register(int $actorId, int $version, array $data): Student
    {
        return DB::transaction(function () use ($actorId, $version, $data): Student {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409, 'Configure the school first.');
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('create', Student::class);
            $sequence = IdentifierSequence::where('kind', 'Student')->where('scope_key', 'global')->lockForUpdate()->first();
            if (! $sequence) {
                if (Student::exists()) {
                    throw ValidationException::withMessages(['identity' => 'Existing students require an approved sequence reconciliation.'])->errorBag('studentRegistration');
                }
                $sequence = IdentifierSequence::forceCreate(['kind' => 'Student', 'scope_key' => 'global', 'next_number' => 1]);
            }
            $number = $sequence->next_number;
            if ($number < 1 || $number > 999999) {
                throw ValidationException::withMessages(['identity' => 'The permanent Student ID sequence is exhausted.'])->errorBag('studentRegistration');
            }
            $code = 'ST'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
            if (Student::where('student_code', '>=', $code)->exists()) {
                throw ValidationException::withMessages(['identity' => 'Identifier collision: approved sequence reconciliation is required.'])->errorBag('studentRegistration');
            }
            $values = array_intersect_key($data, array_flip(['full_name', 'dob', 'gender', 'admission_date', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email']));
            foreach ($values as $key => $value) {
                if (is_string($value)) {
                    $values[$key] = \Normalizer::normalize(trim($value), \Normalizer::FORM_C);
                }
            }
            if (! empty($values['email'])) {
                $values['email'] = mb_strtolower($values['email']);
            }
            $student = Student::forceCreate($values + ['student_code' => $code, 'status' => 'Active', 'identity_revision' => 1]);
            $sequence->next_number = $number + 1;
            $sequence->save();
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'student.registered', 'entity_type' => 'Student', 'entity_id' => $student->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => null, 'after_data' => ['student_code' => $code, 'status' => 'Active', 'identity_revision' => 1], 'occurred_at' => now()]);

            return $student;
        }, 3);
    }
}
