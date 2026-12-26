<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class AdminDashboardTest extends StaffPreviewTestCase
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

    public function test_dashboard_actions_link_to_existing_previews(): void
    {
        $this->get('/admin/dashboard')->assertOk()
            ->assertSee('href="'.route('admin.marks-entry').'"', false)
            ->assertSee('href="'.route('admin.results').'"', false)
            ->assertSee('href="'.route('admin.results').'#review"', false)
            ->assertDontSee('data-preview-title="Enter Marks"', false)
            ->assertDontSee('data-preview-title="Generate Result"', false);
        $this->get('/admin/marks-entry')->assertOk();
        $this->get('/admin/results')->assertOk()->assertSee('id="review"', false);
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
            ->assertSee('Final Examination (2083) — Marks entry in progress.')
            ->assertSee('Verify results: Second Terminal (Class 9)')
            ->assertSee('Enter marks: Class 10 – Social Studies')
            ->assertDontSee('Notifications:')
            ->assertDontSee('Results awaiting verification.');
    }
}
