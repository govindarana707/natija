<?php

namespace Tests\Feature;

use Tests\Support\StaffPreviewTestCase;

class TeacherClassesTest extends StaffPreviewTestCase
{
    public function test_read_only_page_and_active_navigation_without_database(): void
    {
        config(['database.default' => 'unconfigured']);
        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $response = $this->get('/teacher/classes')->assertOk()->assertSee('Subject Code')
                ->assertSee('Subject Name')->assertSee('Total Students')->assertSee('Academic session');
            $html = $response->getContent();
            $this->assertMatchesRegularExpression('/href="[^" ]*\/teacher\/classes"[^>]*aria-current="page"/', $html);
            $this->assertDoesNotMatchRegularExpression('/href="[^" ]*\/teacher\/dashboard"[^>]*aria-current="page"/', $html);
            preg_match('/<main\b[^>]*>(.*?)<\/main>/s', $html, $main);
            $this->assertStringNotContainsString('<form', $main[1]);
            $this->assertStringNotContainsString('/admin/', $html);
        }
    }

    public function test_preview_rejects_writes_and_is_not_available_in_production(): void
    {
        $this->post('/teacher/classes')->assertStatus(405);
        $this->app['env'] = 'production';
        $this->get('/teacher/classes')->assertNotFound();
    }
}
