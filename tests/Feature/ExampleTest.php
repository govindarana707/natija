<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_redirects_to_staff_preview_in_local_and_testing(): void
    {
        config(['database.default' => 'unconfigured']);

        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $this->get('/')->assertRedirect(route('preview.login'));
        }
    }

    public function test_root_does_not_expose_previews_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/')->assertNotFound();
    }
}
