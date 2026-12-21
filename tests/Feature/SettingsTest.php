<?php

namespace Tests\Feature;

use Tests\TestCase;

class SettingsTest extends TestCase
{
    public function test_settings_preview_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/admin/settings')->assertOk()->assertSee('School profile')
            ->assertSee('Principal name')->assertSee('Logo preview')
            ->assertSee('Save School Preview')->assertSee('Cancel School Changes');
    }

    public function test_settings_preview_is_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/settings')->assertNotFound();
    }
}
