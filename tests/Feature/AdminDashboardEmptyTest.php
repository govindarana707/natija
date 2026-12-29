<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\AcademicDatabaseTestCase;

class AdminDashboardEmptyTest extends AcademicDatabaseTestCase
{
    public function test_empty_academic_database_and_missing_school_profile(): void
    {
        foreach (glob(database_path('migrations/2026_*.php')) as $file) {
            if (basename($file) !== '2026_12_22_000100_create_identity_and_academic_foundation.php') {
                $this->migrateFile(basename($file));
            }
        }
        $this->withoutVite();
        $admin = User::forceCreate(['name' => 'Empty School Admin', 'username' => 'empty.admin', 'password' => 'synthetic-only', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $response = $this->actingAs($admin)->withSession(['staff_auth_version' => 1])->get('/admin/dashboard')->assertOk()->assertSee('School profile not configured')->assertSee('No Active academic session')->assertSee('No recent academic activities.')->assertDontSee('Frontend preview')->assertDontSee('Sample data');
        $this->assertSame([0, 0, 0, 0], array_column($response->viewData('statistics'), 'value'));
        $this->assertSame([], $response->viewData('examinations'));
        $this->assertSame([], $response->viewData('pendingWork'));
    }
}
