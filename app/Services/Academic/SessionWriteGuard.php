<?php

namespace App\Services\Academic;

use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SessionWriteGuard
{
    public static function actor(int $id, int $version): User
    {
        abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409, 'Configure the school profile first.');
        $actor = User::whereKey($id)->lockForUpdate()->first();
        abort_unless($actor && $actor->auth_version === $version, 403);
        Gate::forUser($actor)->authorize('create', AcademicSession::class);

        return $actor;
    }

    public static function dates(array $data, ?int $except = null): void
    {
        if (AcademicSession::where('status', 'Planned')->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'Planned session date ranges must not overlap.'])->errorBag('sessionCreation');
        }
    }
}
