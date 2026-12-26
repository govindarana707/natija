<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class TeacherDashboardTest extends StaffPreviewTestCase
{
    public function test_teacher_preview_loads_with_synthetic_staff_session_without_database(): void
    {
        config(['database.default' => 'unconfigured']);
        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $response = $this->get('/teacher/dashboard')->assertOk()->assertSee('Teacher Dashboard')
                ->assertSee('My Classes &amp; Subjects', false)->assertSee('Marks Entry')
                ->assertSee('Submitted Marks')->assertSee('My Profile')->assertSee('Logout')
                ->assertSee('Preview limitations')->assertSee('images/branding/natija-logo-compact.png', false);
            $html = $response->getContent();
            $this->assertStringNotContainsString('/admin/', $html);
            $this->assertStringNotContainsString('Administrator', $html);
        }
    }

    public function test_teacher_dashboard_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->get('/teacher/dashboard')->assertNotFound();
    }

    public function test_teacher_navigation_uses_a_csrf_protected_post_logout(): void
    {
        $this->get('/teacher/dashboard')->assertOk()
            ->assertSee('method="POST" action="'.route('staff.logout').'"', false)
            ->assertSee('name="_token"', false)
            ->assertDontSee('data-teacher-preview-link', false);
    }
}
