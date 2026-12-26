<?php

namespace App\Authorization;

use App\Models\User;

class StaffPermissions
{
    public const PORTALS = ['Admin' => 'access-admin-portal', 'Teacher' => 'access-teacher-portal'];

    public const ROLE_ABILITIES = [
        'access-admin-portal' => ['Admin'],
        'access-teacher-portal' => ['Teacher'],
        'manage-staff-accounts' => ['Admin'],
    ];

    public static function supported(User $user): bool
    {
        return array_key_exists($user->role ?? '', self::PORTALS);
    }

    public static function eligible(User $user): bool
    {
        return $user->getKey() !== null && self::supported($user) && $user->status === 'Active'
            && is_int($user->auth_version) && $user->auth_version >= 1
            && is_bool($user->must_change_password) && ! $user->temporaryPasswordIsExpired();
    }

    public static function ready(User $user): bool
    {
        return self::eligible($user) && $user->must_change_password === false;
    }

    public static function allows(User $user, string $ability): bool
    {
        return self::ready($user) && in_array($user->role, self::ROLE_ABILITIES[$ability] ?? [], true);
    }
}
