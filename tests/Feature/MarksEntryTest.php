<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class MarksEntryTest extends StaffPreviewTestCase
{
    public function test_marks_preview_loads_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/marks-entry')->assertOk()->assertSee('Marks Entry')
            ->assertSee('Student marks')->assertSee('Examination')->assertSee('Entry status')
            ->assertSee('Theory')->assertSee('Practical')->assertSee('Absent')
            ->assertSee('Save Draft')->assertSee('Submit Preview')
            ->assertSee('Blank is missing, not zero.');
    }

    public function test_marks_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/marks-entry')->assertNotFound();
    }
}
