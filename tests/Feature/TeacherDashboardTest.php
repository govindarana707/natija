<?php

namespace Tests\Feature;

use Tests\TestCase;

class TeacherDashboardTest extends TestCase
{
    public function test_teacher_preview_loads_without_login_or_database(): void
    {
        config(['database.default' => 'unconfigured']);
        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $response = $this->get('/teacher/dashboard')->assertOk()->assertSee('Teacher Dashboard')
                ->assertSee('My Classes &amp; Subjects', false)->assertSee('Marks Entry')
                ->assertSee('Submitted Marks')->assertSee('My Profile')->assertSee('Logout')
                ->assertSee('Pending teacher modules')->assertSee('images/branding/natija-logo-compact.png', false);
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

    public function test_login_offers_hidden_teacher_preview_link_without_authentication_handler(): void
    {
        $this->get('/login')->assertOk()->assertSee('href="'.route('teacher.dashboard').'"', false)
            ->assertSee('data-teacher-preview-link hidden', false);
        $this->post('/login', [])->assertStatus(405);
    }
}
