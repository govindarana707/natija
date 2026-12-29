<?php

namespace Tests\Support;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

final class CombinedTeacherFixtures
{
    public static function asTeacher(User $user): void
    {
        $profile = Schema::hasColumn('users', 'teacher_code')
            ? self::profile(['teacher_code' => 'TCH9999', 'full_name' => $user->name]) : [];
        $user->forceFill(['role' => 'Teacher'] + $profile)->save();
    }

    public static function account(array $values): User
    {
        if (($values['role'] ?? 'Admin') === 'Teacher') {
            $values += self::profile();
        }

        return User::forceCreate($values);
    }

    public static function profile(array $values = []): array
    {
        if (array_key_exists('email', $values)) {
            $values['profile_email'] = $values['email'];
            unset($values['email']);
        }
        unset($values['user_id']);

        return array_replace(['teacher_code' => 'TCH'.str_pad((string) (User::where('role', 'Teacher')->count() + 1), 4, '0', STR_PAD_LEFT), 'full_name' => 'Synthetic Teacher', 'gender' => 'Synthetic', 'dob' => '1990-01-01', 'phone' => '000', 'address' => 'Synthetic address', 'qualification' => 'Synthetic qualification', 'designation' => 'Teacher', 'joining_date' => '2025-01-01', 'employment_status' => 'Active', 'teacher_created_at' => now(), 'teacher_updated_at' => now()], $values);
    }

    public static function create(array $values): Teacher
    {
        $profile = self::profile($values);
        if (isset($values['user_id'])) {
            $user = User::findOrFail($values['user_id']);
            $user->forceFill($profile)->save();
        } else {
            $user = User::forceCreate(['name' => $profile['full_name'], 'username' => 'fixture.'.bin2hex(random_bytes(6)), 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1] + $profile);
        }

        return Teacher::findOrFail($user->id);
    }
}
