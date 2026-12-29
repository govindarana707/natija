<?php

namespace App\Services\Teachers;

use App\Models\AuditEvent;
use App\Models\IdentifierSequence;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Staff\IssuedStaffCredential;
use App\Services\Staff\StaffAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterTeacher
{
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['identity' => $message])->errorBag('teacherRegistration');
    }

    public function register(int $actorId, int $version, array $data): IssuedStaffCredential
    {
        return DB::transaction(function () use ($actorId, $version, $data): IssuedStaffCredential {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409, 'Configure the school first.');
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('create', Teacher::class);
            $sequence = IdentifierSequence::where('kind', 'Teacher')->where('scope_key', 'global')->lockForUpdate()->first();
            if (! $sequence) {
                if (Teacher::exists()) {
                    $this->fail('Existing profiles require approved Teacher sequence reconciliation.');
                }$sequence = IdentifierSequence::forceCreate(['kind' => 'Teacher', 'scope_key' => 'global', 'next_number' => 1]);
            }
            $number = $sequence->next_number;
            if ($number < 1 || $number > 9999) {
                $this->fail('The permanent Teacher ID sequence is exhausted.');
            }$code = 'TCH'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
            if (Teacher::where('teacher_code', '>=', $code)->exists()) {
                $this->fail('Teacher identifier collision or backwards counter requires approved reconciliation.');
            }
            $values = array_intersect_key($data, array_flip(['full_name', 'gender', 'dob', 'phone', 'email', 'address', 'qualification', 'designation', 'joining_date']));
            foreach ($values as $key => $value) {
                if (is_string($value)) {
                    $values[$key] = \Normalizer::normalize(trim($value), \Normalizer::FORM_C);
                }
            }
            if (! empty($values['email'])) {
                $values['email'] = mb_strtolower($values['email']);
            }
            $values['profile_email'] = $values['email'] ?? null;
            unset($values['email']);
            $issued = app(StaffAccounts::class)->provisionTeacher($actorId, $version,
                ['name' => $values['full_name'], 'username' => $data['username'], 'email' => $data['login_email'] ?? null],
                $values + ['teacher_code' => $code]);
            $sequence->next_number = $number + 1;
            $sequence->save();
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'teacher.registered', 'entity_type' => 'User', 'entity_id' => $issued->user->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => null, 'after_data' => ['teacher_code' => $code, 'employment_status' => 'Active'], 'occurred_at' => now()]);

            return $issued;
        }, 3);
    }
}
