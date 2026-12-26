<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class AssignmentsTest extends StaffPreviewTestCase
{
    public function test_assignment_preview_loads_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/teacher-assignments')->assertOk()->assertSee('Subject Assignments')
            ->assertSee('Add Assignment')->assertSee('Academic session')->assertSee('Save Assignment');
    }

    public function test_assignment_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/teacher-assignments')->assertNotFound();
    }
}
