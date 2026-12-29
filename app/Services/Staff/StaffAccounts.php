<?php

namespace App\Services\Staff;

use App\Models\SchoolProfile;
use App\Models\User;
use App\Rules\StaffPassword;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffAccounts
{
    private function temporaryPassword(): array
    {
        $plain = Str::password(24);
        Validator::make(['password' => $plain], ['password' => ['bail', 'required', 'string', ...StaffPassword::rules()]])->validate();

        return [$plain, Hash::make($plain)];
    }

    private function lockScope(int $actorId, int $version, ?int $targetId = null): array
    {
        if (! SchoolProfile::whereKey(1)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['account' => 'Configure the school profile before managing staff accounts.']);
        }
        // The school row serializes every account-status/provision/reset operation.
        $ids = User::where('role', 'Admin')->where('status', 'Active')->pluck('id')->all();
        $users = User::whereIn('id', array_unique(array_filter([...$ids, $actorId, $targetId])))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $actor = $users->get($actorId);
        abort_unless($actor && $actor->auth_version === $version, 403);
        Gate::forUser($actor)->authorize('manage-staff-accounts');
        $target = $targetId === null ? null : $users->get($targetId);
        abort_if($targetId !== null && ! $target, 404);

        return [$actor, $target, $users];
    }

    public function provision(int $actorId, int $version, array $data): IssuedStaffCredential
    {
        if (($data['role'] ?? null) !== 'Admin') {
            throw ValidationException::withMessages(['role' => 'Register the Teacher and account together through Teacher registration.']);
        }

        return $this->createAccount($actorId, $version, $data, null);
    }

    public function provisionTeacher(int $actorId, int $version, array $data, array $profile): IssuedStaffCredential
    {
        $profile = array_intersect_key($profile, array_flip(['teacher_code', 'full_name', 'gender', 'dob', 'phone', 'profile_email', 'address', 'qualification', 'designation', 'joining_date']));
        $profile += ['employment_status' => 'Active', 'teacher_created_at' => now(), 'teacher_updated_at' => now()];

        return $this->createAccount($actorId, $version, array_replace($data, ['role' => 'Teacher']), $profile);
    }

    private function createAccount(int $actorId, int $version, array $data, ?array $profile): IssuedStaffCredential
    {
        [$plain, $hash] = $this->temporaryPassword();
        try {
            $user = DB::transaction(function () use ($actorId, $version, $data, $hash, $profile): User {
                [$actor] = $this->lockScope($actorId, $version);
                Gate::forUser($actor)->authorize('create', User::class);
                $user = User::forceCreate([
                    'name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'] ?? null,
                    'password' => $hash, 'role' => $data['role'], 'status' => 'Active', 'must_change_password' => true,
                    'temporary_password_expires_at' => now()->addHours(24), 'auth_version' => 1,
                ] + ($profile ?? []));
                StaffAudit::record($actor, $user, 'staff.account_provisioned');

                return $user->fresh();
            }, 3);
        } catch (QueryException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['account' => 'The username, email or teacher profile is already assigned.']);
            }
            throw $error;
        }

        return new IssuedStaffCredential($user, $plain);
    }

    public function reset(int $actorId, int $version, int $targetId): IssuedStaffCredential
    {
        [$plain, $hash] = $this->temporaryPassword();
        $user = DB::transaction(function () use ($actorId, $version, $targetId, $hash): User {
            [$actor, $target] = $this->lockScope($actorId, $version, $targetId);
            Gate::forUser($actor)->authorize('resetPassword', $target);
            $before = StaffAudit::snapshot($target);
            $target->forceFill([
                'password' => $hash, 'must_change_password' => true, 'temporary_password_expires_at' => now()->addHours(24),
                'auth_version' => $target->auth_version + 1, 'remember_token' => Str::random(60),
            ])->save();
            DB::table('sessions')->where('user_id', $targetId)->delete();
            StaffAudit::record($actor, $target, 'staff.temporary_password_reset', $before);

            return $target;
        }, 3);

        return new IssuedStaffCredential($user, $plain);
    }

    public function status(int $actorId, int $version, int $targetId, string $status): User
    {
        abort_unless(in_array($status, ['Active', 'Disabled'], true), 422);

        return DB::transaction(function () use ($actorId, $version, $targetId, $status): User {
            [$actor, $target, $users] = $this->lockScope($actorId, $version, $targetId);
            Gate::forUser($actor)->authorize('updateStatus', $target);
            if ($target->status === $status) {
                return $target;
            }
            if ($status === 'Disabled' && $target->role === 'Admin'
                && $users->where('role', 'Admin')->where('status', 'Active')->count() <= 1) {
                throw ValidationException::withMessages(['account' => 'The last active administrator cannot be disabled.']);
            }
            if ($status === 'Active' && $target->role === 'Teacher' && ! $target->teacher()->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['account' => 'An active Teacher account requires a linked teacher profile.']);
            }
            $before = StaffAudit::snapshot($target);
            $target->forceFill([
                'status' => $status, 'disabled_at' => $status === 'Disabled' ? now() : null,
                'auth_version' => $target->auth_version + 1, 'remember_token' => Str::random(60),
            ])->save();
            DB::table('sessions')->where('user_id', $targetId)->delete();
            StaffAudit::record($actor, $target, 'staff.account_status_changed', $before);

            return $target;
        }, 3);
    }
}
