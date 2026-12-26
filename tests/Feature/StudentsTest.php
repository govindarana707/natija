<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class StudentsTest extends StaffPreviewTestCase
{
    public function test_students_preview_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/students')->assertOk()->assertSee('Student ID')
            ->assertSee('Roll No.')->assertSee('Search students')->assertSee('Academic session')
            ->assertSee('Student pages')->assertSee('Synthetic students only')
            ->assertSee('Student identity')->assertSee('Academic enrollment')
            ->assertSee('Date of birth (AD)')->assertSee('Guardian contact')
            ->assertSee('Add Student')->assertSee('Student details');
    }

    public function test_students_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/students')->assertNotFound();
    }
}
