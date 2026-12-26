<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class ExaminationsTest extends StaffPreviewTestCase
{
    public function test_exam_preview_loads_without_a_database(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/examinations')->assertOk()->assertSee('Add Examination')
            ->assertSee('Exam type')->assertSee('Start date (AD)')->assertSee('Save Examination')
            ->assertSee('Subject Configuration')->assertSee('Pass Marks')->assertSee('Theory maximum')
            ->assertSee('Save Schedule')->assertSee('Apply Symbol Preview')->assertSee('Symbol number');
    }

    public function test_exam_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/examinations')->assertNotFound();
    }
}
