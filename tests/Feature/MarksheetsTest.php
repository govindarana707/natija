<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class MarksheetsTest extends StaffPreviewTestCase
{
    public function test_marksheet_preview_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/marksheets')->assertOk()->assertSee('NOT AN OFFICIAL MARKSHEET')
            ->assertSee('Download PDF')->assertSee('generation pending')->assertSee('Print Mock Marksheet')
            ->assertSee('Padmakanya Secondary School')->assertSee('GPA')
            ->assertSee('Percentage')->assertSee('Class Teacher')->assertSee('Principal');
    }

    public function test_marksheet_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/marksheets')->assertNotFound();
    }
}
