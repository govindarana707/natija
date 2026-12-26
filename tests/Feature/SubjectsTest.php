<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class SubjectsTest extends StaffPreviewTestCase
{
    public function test_subjects_preview_loads_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/subjects')->assertOk()->assertSee('Subject Code')
            ->assertSee('Subject Name')->assertSee('Add Subject')->assertSee('Academic session')
            ->assertSee('Search subjects')->assertSee('Changes reset on refresh.');
    }

    public function test_subjects_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/subjects')->assertNotFound();
    }
}
