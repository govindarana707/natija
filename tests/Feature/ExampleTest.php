<?php

namespace Tests\Feature;

use Tests\Support\AcademicDatabaseTestCase;

class ExampleTest extends AcademicDatabaseTestCase
{
    public function test_root_and_results_are_public_and_private_in_local_and_testing(): void
    {
        $this->withoutVite();
        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            foreach (['/', '/results'] as $url) {
                $this->get($url)->assertOk()->assertViewIs('portal.published-results')
                    ->assertSee('Symbol Number')->assertSee('View Examination Result')
                    ->assertSee('No login or account registration is required.')
                    ->assertSee('href="'.route('preview.login').'"', false)
                    ->assertSee('autocomplete="off"', false)->assertSee('name="dob"', false)
                    ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
            }
        }
    }

    public function test_production_has_public_lookup_without_preview_routes(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'production';
        $this->get('/')->assertOk()->assertViewIs('portal.published-results')->assertDontSee('Mock preview');
        $this->get('/results/view')->assertNotFound();
        $this->get('/admin/dashboard')->assertRedirect('/login');
    }
}
