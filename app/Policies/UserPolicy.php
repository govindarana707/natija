<?php

namespace App\Policies;

use App\Authorization\StaffPermissions;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'manage-staff-accounts');
    }

    public function create(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'manage-staff-accounts');
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $this->create($actor) && $target->getKey() !== null && StaffPermissions::supported($target);
    }

    public function updateStatus(User $actor, User $target): bool
    {
        return $this->resetPassword($actor, $target);
    }

    public function view(User $actor, User $target): bool
    {
        return StaffPermissions::ready($actor) && $this->owns($actor, $target);
    }

    public function updatePassword(User $actor, User $target): bool
    {
        // Mandatory first changes are permitted; access to other portal actions is not.
        return StaffPermissions::eligible($actor) && $this->owns($actor, $target);
    }

    private function owns(User $actor, User $target): bool
    {
        return $actor->getKey() !== null && $target->getKey() !== null
            && (string) $actor->getKey() === (string) $target->getKey();
    }
}
