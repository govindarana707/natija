<?php

namespace Tests\Support;

use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;

abstract class TeacherManagementTestCase extends CombinedStaffLifecycleTestCase
{
    // Keep this module's original minimal academic schema: absent marks storage fails closed.
    protected bool $completeTeacherSchema = false;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_000400_create_teacher_assignments_and_sequences.php', '2026_12_22_001600_create_audit_events.php', '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        $this->withoutVite();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'teacher.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    protected function officialTeacher(string $code = 'TCH0001', array $changes = []): Teacher
    {
        return CombinedTeacherFixtures::create(array_replace(['teacher_code' => $code, 'full_name' => 'Synthetic Educator', 'gender' => 'Test label', 'dob' => '1990-01-01', 'phone' => '00000', 'address' => 'Synthetic Address', 'qualification' => 'Synthetic Degree', 'designation' => 'Teacher', 'joining_date' => '2025-01-01', 'photo_path' => 'private/never-expose'], $changes));
    }
}
