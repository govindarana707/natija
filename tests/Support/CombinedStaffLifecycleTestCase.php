<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

abstract class CombinedStaffLifecycleTestCase extends StaffLifecycleTestCase
{
    protected bool $completeTeacherSchema = true;

    protected function setUp(): void
    {
        parent::setUp();
        $files = $this->completeTeacherSchema ? glob(database_path('migrations/2026_*.php')) : array_map(fn ($name) => database_path('migrations/'.$name), [
            '2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_000300_create_rolls_and_enrollments.php',
            '2026_12_22_000400_create_teacher_assignments_and_sequences.php', '2026_12_29_010000_merge_teacher_profiles_into_users.php',
            '2026_12_29_010100_retire_legacy_teachers.php',
        ]);
        $paths = array_map(fn ($path) => 'database/migrations/'.basename($path), $files);
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'academic_testing', '--path' => $paths, '--force' => true]), Artisan::output());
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
