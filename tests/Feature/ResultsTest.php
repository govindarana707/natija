<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class ResultsTest extends StaffPreviewTestCase
{
    public function test_results_preview_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/results')->assertOk()->assertSee('Results Management')
            ->assertSee('Load Processing Preview')->assertSee('Marks completion')->assertSee('Mock score')
            ->assertSee('Mock rank')->assertSee('No ranking algorithm')
            ->assertSee('Verify Preview')->assertSee('Publish Preview')
            ->assertSee('Confirm Preview')->assertSee('Cancel')->assertSee('actual publication');
    }

    public function test_results_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/results')->assertNotFound();
    }
}
