<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class TeacherSubmissionsTest extends StaffPreviewTestCase
{
    public function test_submitted_marks_page_is_read_only_and_has_teacher_navigation(): void
    {
        config(['database.default' => 'unconfigured']);
        $response = $this->get('/teacher/submitted-marks')->assertOk()
            ->assertSee('Submitted Marks')->assertSee('Submission date')->assertSee('Status')
            ->assertSee('Correct Marks')->assertSee('read-only preview')->assertSee('Alternative snapshot');
        $html = $response->getContent();
        $this->assertStringNotContainsString('/admin/', $html);
        preg_match('/<main\b[^>]*>(.*?)<\/main>/s', $html, $main);
        $this->assertStringNotContainsString('<form', $main[1]);
        $this->assertStringNotContainsString('<input', $main[1]);
        $this->assertMatchesRegularExpression('/href="[^" ]*\/teacher\/submitted-marks"[^>]*aria-current="page"/', $html);
        $this->get('/teacher/marks-entry?returned=returned')->assertOk()->assertSee('data-teacher-marks', false);
    }

    public function test_submitted_marks_preview_rejects_writes_and_production_access(): void
    {
        $this->post('/teacher/submitted-marks')->assertStatus(405);
        $this->app['env'] = 'production';
        $this->get('/teacher/submitted-marks')->assertNotFound();
    }
}
