<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    public function test_local_preview_renders_the_shared_admin_navigation(): void
    {
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Padmakanya Secondary School')
            ->assertSee('aria-controls="academic-menu"', false)
            ->assertSee('aria-controls="teachers-menu"', false)
            ->assertSee('aria-controls="results-menu"', false)
            ->assertSee('Sample data');
    }

    public function test_frontend_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/dashboard')->assertNotFound();
    }

    public function test_dashboard_shows_consistent_examination_work_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Marks entry in progress.')
            ->assertSee('Published')
            ->assertSee('Marks Entry Pending')
            ->assertSee('Awaiting Verification')
            ->assertSee('7/9 (78%)')
            ->assertSee('Verify results: First Terminal (Class 9)')
            ->assertSee('Notifications: 2 pending tasks')
            ->assertDontSee('Results awaiting verification.');
    }
}
