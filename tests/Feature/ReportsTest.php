<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class ReportsTest extends StaffPreviewTestCase
{
    public function test_reports_load_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/reports')->assertOk()->assertSee('Examination summary (mock)')
            ->assertSee('Class-wise results (mock)')->assertSee('Subject-wise performance (mock)');
    }

    public function test_reports_are_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/reports')->assertNotFound();
    }
}
