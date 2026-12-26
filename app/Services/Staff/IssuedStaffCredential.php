<?php

namespace App\Services\Staff;

use App\Models\User;
use LogicException;
use SensitiveParameter;

class IssuedStaffCredential
{
    public function __construct(public readonly User $user, #[SensitiveParameter] private ?string $password) {}

    public function takePassword(): string
    {
        if ($this->password === null) {
            throw new LogicException('Temporary credential was already consumed.');
        }
        $password = $this->password;
        $this->password = null;

        return $password;
    }

    public function __serialize(): array
    {
        throw new LogicException('Temporary credentials cannot be serialized.');
    }

    public function __debugInfo(): array
    {
        return ['user_id' => $this->user->id, 'password' => '[redacted]'];
    }
}
