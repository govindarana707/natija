<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

abstract class StaffLifecycleTestCase extends AcademicDatabaseTestCase
{
    protected const CURRENT = 'current staff password';

    protected int $breachResponseStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response(str_repeat('0', 35).':0', $this->breachResponseStatus));
    }

    protected function account(array $attributes = []): User
    {
        return User::forceCreate(array_replace([
            'name' => 'Synthetic Staff', 'username' => 'test.staff', 'email' => 'staff@example.test',
            'password' => Hash::make(self::CURRENT), 'role' => 'Admin', 'status' => 'Active',
            'must_change_password' => false,
        ], $attributes))->fresh();
    }

    protected function signIn(User $user): void
    {
        $this->actingAs($user);
        $this->withSession(['staff_auth_version' => $user->auth_version]);
    }
}
