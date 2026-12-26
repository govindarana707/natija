<?php

namespace Tests\Support;

use App\Models\User;
use Tests\TestCase;

abstract class StaffPreviewTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // View regressions use an explicit synthetic principal; real login is tested on isolated MySQL.
        $this->signInPreviewAs(str_starts_with(class_basename($this), 'Teacher') && class_basename($this) !== 'TeachersTest' ? 'Teacher' : 'Admin');
    }

    protected function signInPreviewAs(string $role): void
    {
        $this->actingAs((new User)->forceFill([
            'id' => 999, 'name' => 'Synthetic UI Principal', 'role' => $role, 'status' => 'Active',
            'must_change_password' => false, 'auth_version' => 1,
        ]));
        $this->withSession(['staff_auth_version' => 1]);
    }
}
