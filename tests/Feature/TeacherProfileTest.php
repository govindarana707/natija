<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class TeacherProfileTest extends StaffPreviewTestCase
{
    public function test_read_only_profile_and_real_password_form_load_without_database(): void
    {
        config(['database.default' => 'unconfigured']);
        $response = $this->get('/teacher/profile')->assertOk()->assertSee('Personal information')
            ->assertSee('Professional information')->assertSee('Account details')
            ->assertSee('Current password')->assertSee('New password')->assertSee('Confirm password')
            ->assertSee('Change Password')->assertSee('signed-in account password')
            ->assertSee('method="POST" action="'.route('staff.password.update').'"', false);
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/href="[^" ]*\/teacher\/profile"[^>]*aria-current="page"/', $html);
        $this->assertStringNotContainsString('/admin/', $html);
        $this->assertSame(3, substr_count($html, 'type="password"'));
        preg_match('/<main\b[^>]*>(.*?)<\/main>/s', $html, $main);
        $this->assertStringContainsString('name="current_password"', $main[1]);
        $this->assertStringNotContainsString('data-password-form', $main[1]);
        $this->assertStringNotContainsString('aria-invalid="true"', $html);
    }

    public function test_profile_has_no_write_endpoint_and_is_local_testing_only(): void
    {
        $this->post('/teacher/profile')->assertStatus(405);
        $this->app['env'] = 'local';
        $this->get('/teacher/profile')->assertOk();
        $this->app['env'] = 'production';
        $this->get('/teacher/profile')->assertNotFound();
    }

    public function test_teacher_account_settings_keeps_profile_and_admin_links_to_real_password_form(): void
    {
        foreach (['dashboard', 'classes', 'marks-entry', 'submitted-marks', 'profile'] as $page) {
            $this->get('/teacher/'.$page)->assertOk()
                ->assertSee('<a class="dropdown-item" href="'.route('teacher.profile').'">Account settings</a>', false)
                ->assertDontSee('data-preview-title="Account settings"', false);
        }

        $this->get('/teacher/profile')->assertOk()->assertSee('id="change-password-heading"', false);
        $this->signInPreviewAs('Admin');
        $this->get('/admin/dashboard')->assertOk()
            ->assertSee('href="'.route('staff.password.edit').'"', false)
            ->assertDontSee('<a class="dropdown-item" href="'.route('teacher.profile').'">Account settings</a>', false);
    }
}
