<?php

namespace App\Services\Staff;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class PasswordLifecycle
{
    public function change(int $id, int $version, #[SensitiveParameter] string $current, #[SensitiveParameter] string $password): User
    {
        $hash = Hash::make($password);

        return DB::transaction(function () use ($id, $version, $current, $hash): User {
            $user = User::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'Active' && in_array($user->role, ['Admin', 'Teacher'], true)
                && $user->auth_version === $version && ! $user->temporaryPasswordIsExpired(), 403);
            if (! Hash::check($current, $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            $before = StaffAudit::snapshot($user);
            $user->forceFill([
                'password' => $hash, 'must_change_password' => false, 'temporary_password_expires_at' => null,
                'password_changed_at' => now(), 'auth_version' => $user->auth_version + 1,
                'remember_token' => Str::random(60),
            ])->save();
            DB::table('sessions')->where('user_id', $id)->delete();
            StaffAudit::record($user, $user, 'staff.password_changed', $before);

            return $user;
        }, 3);
    }
}
