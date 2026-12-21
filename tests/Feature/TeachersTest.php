<?php

namespace Tests\Feature;

use Tests\TestCase;

class TeachersTest extends TestCase
{
    public function test_teacher_preview_loads_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/teachers')->assertOk()->assertSee('Teacher ID')
            ->assertSee('Search teachers')->assertSee('Add Teacher')->assertSee('Teacher details');
    }

    public function test_teacher_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/teachers')->assertNotFound();
    }
}
