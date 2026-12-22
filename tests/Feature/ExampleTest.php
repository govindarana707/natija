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
                ->assertSee('Examination')->assertSee('Symbol Number')->assertSee('Date of Birth (AD)')
                ->assertSee('href="'.route('preview.login').'"', false)
                ->assertSee('No login or account registration is required.')
                ->assertSee('administrators and teachers only')
                ->assertSee('Padmakanya Secondary School')->assertSee('data-lookup-form', false)
                ->assertSee('images/branding/natija-logo-compact.png', false)
                ->assertSee('Search Again')->assertSee('Download PDF');
            $this->get('/results')->assertOk()->assertSee('Symbol Number')->assertSee('Date of Birth (AD)');
        }
    }

    public function test_root_does_not_expose_previews_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/')->assertNotFound();
    }
}
