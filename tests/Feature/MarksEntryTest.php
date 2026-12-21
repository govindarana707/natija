<?php

namespace Tests\Feature;

use Tests\TestCase;

class MarksEntryTest extends TestCase
{
    public function test_marks_preview_loads_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/marks-entry')->assertOk()->assertSee('Marks Entry')
            ->assertSee('Student marks')->assertSee('Examination')->assertSee('Entry status');
    }

    public function test_marks_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/marks-entry')->assertNotFound();
    }
}
