<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Tests\Support\ExaminationWorkflowTestCase;

class StudentPortalTest extends ExaminationWorkflowTestCase
{
    public function test_real_public_empty_state_preserves_branding_without_synthetic_controls(): void
    {
        Auth::logout();
        $this->assertGuest();
        foreach (['/', '/results'] as $url) {
            $this->get($url)->assertOk()->assertSee('Synthetic School')->assertSee('View Examination Result')->assertSee('No published examinations are available.')->assertSee('No login or account registration is required.')->assertSee('images/branding/natija-logo-compact.png', false)->assertDontSee('data-student-portal', false)->assertDontSee('Use synthetic sample inputs')->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->app['env'] = 'production';
        $this->get('/results')->assertOk();
        $this->get('/results/view')->assertNotFound();
    }
}
