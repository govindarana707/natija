<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class TeacherMarksTest extends StaffPreviewTestCase
{
    public function test_teacher_marks_page_reuses_form_and_has_active_teacher_navigation(): void
    {
        config(['database.default' => 'unconfigured']);
        $response = $this->get('/teacher/marks-entry')->assertOk()->assertSee('data-teacher-marks', false)
            ->assertSee('Save Draft')->assertSee('Submit Marks')->assertSee('Confirm Submit')
            ->assertSee('Theory')->assertSee('Practical')->assertSee('Absent')->assertSee('Roll No.')
            ->assertSee('Export Sample')->assertSee('Import Marks')->assertSee('Apply Marks')
            ->assertSee('File contents are never read or uploaded')->assertSee('Synthetic validation scenario');
        $html = $response->getContent();
        $this->assertStringNotContainsString('/admin/', $html);
        $this->assertMatchesRegularExpression('/href="[^" ]*\/teacher\/marks-entry"[^>]*aria-current="page"/', $html);
        $this->get('/teacher/dashboard')->assertOk()->assertSee('data-marks-url="'.route('teacher.marks-entry').'"', false);
    }

    public function test_preview_is_local_only_and_rejects_server_side_submission(): void
    {
        $this->post('/teacher/marks-entry')->assertStatus(405);
        $this->app['env'] = 'production';
        $this->get('/teacher/marks-entry')->assertNotFound();
    }
}
