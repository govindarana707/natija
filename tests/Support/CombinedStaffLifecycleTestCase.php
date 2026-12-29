<?php

namespace Tests\Support;

use App\Models\User;

abstract class CombinedStaffLifecycleTestCase extends StaffLifecycleTestCase
{
    protected bool $completeTeacherSchema = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function account(array $attributes = []): User
    {
        if (($attributes['role'] ?? 'Admin') === 'Teacher') {
            $attributes += CombinedTeacherFixtures::profile();
        }

        return parent::account($attributes);
    }
}
