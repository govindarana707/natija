<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class ClassesTest extends StaffPreviewTestCase
{
    public function test_classes_preview_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/classes')->assertOk()->assertSee('Classes &amp; Sections', false)
            ->assertSee('Add Class')->assertSee('Add Section')->assertSee('Academic session')
            ->assertSee('Class and session')->assertSee('Changes reset on refresh.');
    }

    public function test_classes_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/classes')->assertNotFound();
    }
}
