<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_shows_public_homepage_in_local_and_testing(): void
    {
        config(['database.default' => 'unconfigured']);

        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $this->get('/')->assertOk()->assertViewIs('portal.home')
                ->assertSee('NATIJA')->assertSee('View Result')->assertSee('Staff Login')
                ->assertSee('href="'.route('preview.results').'"', false)
                ->assertSee('href="'.route('preview.login').'"', false)
                ->assertSee('No login or account registration is required.')
                ->assertSee('administrators and teachers only');
            $this->get('/results')->assertOk()->assertSee('Symbol number')->assertSee('Date of birth (AD)');
        }
    }

    public function test_root_does_not_expose_previews_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/')->assertNotFound();
    }
}
