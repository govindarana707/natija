<?php

namespace Tests\Feature;

use Tests\TestCase;

class LoginPreviewTest extends TestCase
{
    public function test_login_preview_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/login')->assertOk()->assertSee('Username or email')
            ->assertSee('Password')->assertSee('Preview Login')->assertSee('No login session')
            ->assertSee('href="'.route('preview.results').'"', false)->assertSee('Student results');
    }

    public function test_login_preview_is_local_only_and_has_no_authentication_handler(): void
    {
        $this->post('/login', [])->assertStatus(405);
        $this->app['env'] = 'production';
        $this->get('/login')->assertNotFound();
    }
}
