<?php

namespace Tests\Feature;

use Tests\TestCase;

class LoginPreviewTest extends TestCase
{
    public function test_login_preview_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/login')->assertOk()->assertSee('Username or email')
            ->assertSee('Password')->assertSee('>Login</button>', false)->assertSee('No login session')
            ->assertSee('href="'.route('preview.results').'"', false)->assertSee('Back to Results')->assertSee('Padmakanya Secondary School')
            ->assertSee('images/branding/natija-logo-compact.png', false)->assertSee('Powered by')
            ->assertSee('<details class="small mt-3">', false)
            ->assertDontSee('aria-invalid="true"', false);
        $this->get('/login')->assertOk()
            ->assertSee('href="'.route('admin.dashboard').'"', false)
            ->assertSee('data-admin-preview-link hidden', false)
            ->assertSee('data-teacher-preview-link hidden', false);
    }

    public function test_login_preview_is_local_only_and_has_no_authentication_handler(): void
    {
        $this->post('/login', [])->assertStatus(405);
        $this->app['env'] = 'production';
        $this->get('/login')->assertNotFound();
    }
}
