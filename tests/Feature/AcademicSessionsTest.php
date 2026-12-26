<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class AcademicSessionsTest extends StaffPreviewTestCase
{
    public function test_sessions_preview_loads_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/academic-sessions')->assertOk()
            ->assertSee('Academic Sessions')->assertSee('Search sessions')
            ->assertSee('Add Session')->assertSee('Start date (AD)')
            ->assertSee('Changes last until this page is refreshed.');
    }

    public function test_sessions_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/academic-sessions')->assertNotFound();
    }
}
