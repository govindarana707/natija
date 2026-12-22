<?php

namespace Tests\Feature;

use Tests\TestCase;

class TeacherProfileTest extends TestCase
{
    public function test_read_only_profile_and_password_preview_load_without_database(): void
    {
        config(['database.default' => 'unconfigured']);
        $response = $this->get('/teacher/profile')->assertOk()->assertSee('Personal information')
            ->assertSee('Professional information')->assertSee('Account details')
            ->assertSee('Current password')->assertSee('New password')->assertSee('Confirm password')
            ->assertSee('Change Password (Preview)')->assertSee('no credentials are stored')
            ->assertSee('The current password is not verified');
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/href="[^" ]*\/teacher\/profile"[^>]*aria-current="page"/', $html);
        $this->assertStringNotContainsString('/admin/', $html);
        $this->assertSame(3, substr_count($html, 'type="password"'));
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*\sname=/', $html);
        $this->assertStringNotContainsString('aria-invalid="true"', $html);
    }

    public function test_profile_has_no_write_endpoint_and_is_local_testing_only(): void
    {
        $this->post('/teacher/profile')->assertStatus(405);
        $this->app['env'] = 'local';
        $this->get('/teacher/profile')->assertOk();
        $this->app['env'] = 'production';
        $this->get('/teacher/profile')->assertNotFound();
    }
}
